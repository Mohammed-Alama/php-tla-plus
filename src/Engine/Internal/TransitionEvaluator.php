<?php

declare(strict_types=1);

namespace TlaPlusPhp\Engine\Internal;

use TlaPlusPhp\Engine\CheckOptions;
use TlaPlusPhp\Engine\CheckResult;
use TlaPlusPhp\Engine\CheckStatus;
use TlaPlusPhp\Exception\StateMutationException;
use TlaPlusPhp\Exception\UnhashableStateException;
use TlaPlusPhp\Specification\ActionDefinition;
use TlaPlusPhp\Specification\Specification;
use TlaPlusPhp\Support\StateHasher;
use TlaPlusPhp\Trace\Counterexample;
use TlaPlusPhp\Trace\Step;
use TlaPlusPhp\Trace\Trace;
use TlaPlusPhp\Trace\ViolationKind;

/**
 * Shared transition, invariant, action-property, constraint, mutation-check, and
 * graph-exploration mechanics reused across BFS, DFS, Simulation, and Replay.
 *
 * @internal
 */
final class TransitionEvaluator
{
    public function __construct(
        private readonly StateHasher $hasher = new StateHasher(),
    ) {}

    public function hasher(): StateHasher
    {
        return $this->hasher;
    }

    public function assertHasInitialStates(Specification $spec): void
    {
        if ($spec->initialStates() === []) {
            throw new \InvalidArgumentException('Specification must define at least one initial state.');
        }
    }

    public function viewHash(Specification $spec, mixed $state): string
    {
        $projector = $spec->viewProjector();
        $projected = $projector !== null ? $projector($state) : $state;

        return $this->hasher->hash($projected);
    }

    public function satisfiesConstraints(Specification $spec, mixed $state): bool
    {
        foreach ($spec->constraints() as $predicate) {
            if (! (bool) $predicate($state)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<string>
     */
    public function failingInvariants(Specification $spec, mixed $state): array
    {
        $failing = [];
        foreach ($spec->invariants() as $name => $predicate) {
            if (! (bool) $predicate($state)) {
                $failing[] = $name;
            }
        }

        return $failing;
    }

    /**
     * @param list<mixed> $args
     *
     * @return list<string>
     */
    public function failingActionProperties(
        Specification $spec,
        mixed $before,
        mixed $after,
        string $actionName,
        array $args,
    ): array {
        $failing = [];
        foreach ($spec->actionProperties() as $name => $predicate) {
            if (! (bool) $predicate($before, $after, $actionName, $args)) {
                $failing[] = $name;
            }
        }

        return $failing;
    }

    /**
     * @return list<list<mixed>>
     */
    public function resolveBindings(ActionDefinition $action, mixed $state): array
    {
        if ($action->over === null) {
            return [[]];
        }

        $domain = $action->over instanceof \Closure ? ($action->over)($state) : $action->over;
        if (! is_iterable($domain)) {
            throw new \UnexpectedValueException(sprintf(
                'Domain closure for action "%s" must return an iterable, got %s.',
                $action->name,
                get_debug_type($domain),
            ));
        }

        $bindings = [];
        foreach ($domain as $item) {
            $bindings[] = [$item];
        }

        return $bindings;
    }

    /**
     * @param list<mixed> $args
     */
    public function isEnabled(ActionDefinition $action, mixed $state, array $args): bool
    {
        if ($action->guard === null) {
            return true;
        }

        return (bool) ($action->guard)($state, ...$args);
    }

    /**
     * @param list<mixed> $args
     */
    public function invokeTransition(ActionDefinition $action, mixed $state, array $args, bool $detectMutation): mixed
    {
        $checkMutation = $detectMutation && $this->hasher->containsObject($state);
        $beforeHash = $checkMutation ? $this->hasher->hash($state) : null;

        $next = ($action->transition)($state, ...$args);

        if ($checkMutation && $this->hasher->hash($state) !== $beforeHash) {
            throw StateMutationException::forAction($action->name);
        }

        return $next;
    }

    public function isTerminal(Specification $spec, mixed $state): bool
    {
        foreach ($spec->terminalPredicates() as $predicate) {
            if ((bool) $predicate($state)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, int>
     */
    public function initialCoverage(Specification $spec): array
    {
        $coverage = [];
        foreach ($spec->actions() as $name => $action) {
            $coverage[$name] = 0;
        }

        return $coverage;
    }

    /**
     * @param array<string, array{parent: string|null, step: Step|null, state: mixed}> $parents
     */
    public function reconstructTrace(array $parents, string $targetHash, ?Step $finalStep = null): Trace
    {
        /** @var list<Step> $steps */
        $steps = [];
        $rootState = $parents[$targetHash]['state'] ?? null;
        $cursor = $targetHash;

        while (isset($parents[$cursor])) {
            $entry = $parents[$cursor];
            if ($entry['parent'] === null) {
                $rootState = $entry['state'];
                break;
            }

            if ($entry['step'] !== null) {
                $steps[] = $entry['step'];
            }
            $cursor = $entry['parent'];
        }

        $orderedSteps = array_reverse($steps);
        if ($finalStep !== null) {
            $orderedSteps[] = $finalStep;
        }

        return new Trace($rootState, $orderedSteps);
    }

    /**
     * @param array<string, int> $coverage
     */
    public function executionError(
        Trace $trace,
        \Throwable $e,
        int $distinctStates,
        int $transitionsEvaluated,
        int $maxDepthReached,
        array $coverage,
        ?int $seed = null,
    ): CheckResult {
        if ($e instanceof StateMutationException || $e instanceof UnhashableStateException) {
            throw $e;
        }

        return new CheckResult(
            CheckStatus::Violated,
            new Counterexample(ViolationKind::ExecutionError, $trace, [], $e, $seed),
            $distinctStates,
            $transitionsEvaluated,
            $maxDepthReached,
            $coverage,
            $seed,
        );
    }

    public function exploreSafety(Specification $spec, CheckOptions $options, bool $depthFirst): CheckResult
    {
        $this->assertHasInitialStates($spec);

        $coverage = $this->initialCoverage($spec);
        /** @var array<string, true> $visited */
        $visited = [];
        /** @var array<string, array{parent: string|null, step: Step|null, state: mixed}> $parents */
        $parents = [];
        /** @var \SplDoublyLinkedList<array{state: mixed, hash: string, depth: int}> $frontier */
        $frontier = new \SplDoublyLinkedList();
        $limitReached = false;
        $transitionsEvaluated = 0;
        $maxDepthReached = 0;

        foreach ($spec->initialStates() as $initialState) {
            try {
                if (! $this->satisfiesConstraints($spec, $initialState)) {
                    continue;
                }

                $viewHash = $this->viewHash($spec, $initialState);
                $isVisited = isset($visited[$viewHash]);

                if (! $isVisited && count($visited) >= $options->maxStates) {
                    $limitReached = true;
                    break;
                }

                if (! $isVisited || $spec->hasCustomView()) {
                    $failingInvs = $this->failingInvariants($spec, $initialState);
                    if ($failingInvs !== []) {
                        return new CheckResult(
                            CheckStatus::Violated,
                            new Counterexample(ViolationKind::InvariantViolation, new Trace($initialState), $failingInvs),
                            count($visited) + ($isVisited ? 0 : 1),
                            $transitionsEvaluated,
                            $maxDepthReached,
                            $coverage,
                        );
                    }
                }

                if (! $isVisited) {
                    $visited[$viewHash] = true;
                    $parents[$viewHash] = ['parent' => null, 'step' => null, 'state' => $initialState];
                    $frontier->push(['state' => $initialState, 'hash' => $viewHash, 'depth' => 0]);
                }
            } catch (\Throwable $e) {
                return $this->executionError(new Trace($initialState), $e, count($visited), $transitionsEvaluated, $maxDepthReached, $coverage);
            }
        }

        if ($depthFirst && $frontier->count() > 1) {
            $frontier = $this->reverseFrontier($frontier);
        }

        while (! $frontier->isEmpty()) {
            /** @var array{state: mixed, hash: string, depth: int} $node */
            $node = $depthFirst ? $frontier->pop() : $frontier->shift();
            $current = $node['state'];
            $currentHash = $node['hash'];
            $depth = $node['depth'];

            if ($depth >= $options->maxDepth) {
                $limitReached = true;
                continue;
            }

            $enabledCount = 0;
            /** @var list<array{state: mixed, hash: string, depth: int}> $discovered */
            $discovered = [];

            foreach ($spec->actions() as $action) {
                try {
                    $bindings = $this->resolveBindings($action, $current);
                } catch (\Throwable $e) {
                    return $this->executionError(
                        $this->reconstructTrace($parents, $currentHash),
                        $e,
                        count($visited),
                        $transitionsEvaluated,
                        $maxDepthReached,
                        $coverage,
                    );
                }

                foreach ($bindings as $args) {
                    try {
                        if (! $this->isEnabled($action, $current, $args)) {
                            continue;
                        }
                    } catch (\Throwable $e) {
                        return $this->executionError(
                            $this->reconstructTrace($parents, $currentHash),
                            $e,
                            count($visited),
                            $transitionsEvaluated,
                            $maxDepthReached,
                            $coverage,
                        );
                    }

                    $enabledCount++;
                    $coverage[$action->name]++;

                    try {
                        $next = $this->invokeTransition($action, $current, $args, $options->detectMutation);
                    } catch (\Throwable $e) {
                        $failedStep = new Step($action->name, $args, $current, null, failed: true);

                        return $this->executionError(
                            $this->reconstructTrace($parents, $currentHash, $failedStep),
                            $e,
                            count($visited),
                            $transitionsEvaluated,
                            $maxDepthReached,
                            $coverage,
                        );
                    }

                    $step = new Step($action->name, $args, $current, $next);

                    try {
                        if (! $this->satisfiesConstraints($spec, $next)) {
                            continue;
                        }

                        $transitionsEvaluated++;

                        $failingProps = $this->failingActionProperties($spec, $current, $next, $action->name, $args);
                        if ($failingProps !== []) {
                            return new CheckResult(
                                CheckStatus::Violated,
                                new Counterexample(
                                    ViolationKind::ActionPropertyViolation,
                                    $this->reconstructTrace($parents, $currentHash, $step),
                                    $failingProps,
                                ),
                                count($visited),
                                $transitionsEvaluated,
                                max($maxDepthReached, $depth + 1),
                                $coverage,
                            );
                        }

                        $nextHash = $this->viewHash($spec, $next);
                        $isVisited = isset($visited[$nextHash]);

                        if (! $isVisited || $spec->hasCustomView()) {
                            $failingInvs = $this->failingInvariants($spec, $next);
                            if ($failingInvs !== []) {
                                return new CheckResult(
                                    CheckStatus::Violated,
                                    new Counterexample(
                                        ViolationKind::InvariantViolation,
                                        $this->reconstructTrace($parents, $currentHash, $step),
                                        $failingInvs,
                                    ),
                                    count($visited) + ($isVisited ? 0 : 1),
                                    $transitionsEvaluated,
                                    max($maxDepthReached, $depth + 1),
                                    $coverage,
                                );
                            }
                        }
                    } catch (\Throwable $e) {
                        return $this->executionError(
                            $this->reconstructTrace($parents, $currentHash, $step),
                            $e,
                            count($visited),
                            $transitionsEvaluated,
                            $maxDepthReached,
                            $coverage,
                        );
                    }

                    if (! $isVisited) {
                        if (count($visited) < $options->maxStates) {
                            $visited[$nextHash] = true;
                            $parents[$nextHash] = ['parent' => $currentHash, 'step' => $step, 'state' => $next];
                            $nextDepth = $depth + 1;
                            $maxDepthReached = max($maxDepthReached, $nextDepth);
                            $discovered[] = ['state' => $next, 'hash' => $nextHash, 'depth' => $nextDepth];
                        } else {
                            $limitReached = true;
                        }
                    }
                }
            }

            if ($enabledCount === 0 && ! $spec->allowsDeadlock()) {
                try {
                    if (! $this->isTerminal($spec, $current)) {
                        return new CheckResult(
                            CheckStatus::Violated,
                            new Counterexample(ViolationKind::Deadlock, $this->reconstructTrace($parents, $currentHash)),
                            count($visited),
                            $transitionsEvaluated,
                            $maxDepthReached,
                            $coverage,
                        );
                    }
                } catch (\Throwable $e) {
                    return $this->executionError(
                        $this->reconstructTrace($parents, $currentHash),
                        $e,
                        count($visited),
                        $transitionsEvaluated,
                        $maxDepthReached,
                        $coverage,
                    );
                }
            }

            if ($depthFirst) {
                $discovered = array_reverse($discovered);
            }

            foreach ($discovered as $item) {
                $frontier->push($item);
            }
        }

        return new CheckResult(
            $limitReached ? CheckStatus::Bounded : CheckStatus::Verified,
            null,
            count($visited),
            $transitionsEvaluated,
            $maxDepthReached,
            $coverage,
        );
    }

    /**
     * @param \SplDoublyLinkedList<array{state: mixed, hash: string, depth: int}> $frontier
     *
     * @return \SplDoublyLinkedList<array{state: mixed, hash: string, depth: int}>
     */
    private function reverseFrontier(\SplDoublyLinkedList $frontier): \SplDoublyLinkedList
    {
        $items = [];
        while (! $frontier->isEmpty()) {
            $items[] = $frontier->pop();
        }

        /** @var \SplDoublyLinkedList<array{state: mixed, hash: string, depth: int}> $reversed */
        $reversed = new \SplDoublyLinkedList();
        foreach ($items as $item) {
            $reversed->push($item);
        }

        return $reversed;
    }
}
