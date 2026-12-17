<?php

declare(strict_types=1);

namespace TlaPlusPhp\Engine;

use TlaPlusPhp\Engine\Internal\BfsEngine;
use TlaPlusPhp\Engine\Internal\DfsEngine;
use TlaPlusPhp\Engine\Internal\SimulationEngine;
use TlaPlusPhp\Engine\Internal\TransitionEvaluator;
use TlaPlusPhp\Exception\ActionPropertyViolationException;
use TlaPlusPhp\Exception\DeadlockException;
use TlaPlusPhp\Exception\InvariantViolationException;
use TlaPlusPhp\Exception\VerificationFailedException;
use TlaPlusPhp\Specification\Specification;
use TlaPlusPhp\Trace\Counterexample;
use TlaPlusPhp\Trace\Step;
use TlaPlusPhp\Trace\Trace;
use TlaPlusPhp\Trace\ViolationKind;

/**
 * Public entry point for checking, verifying, witness searching, and replaying Specifications.
 */
final class ModelChecker
{
    private readonly TransitionEvaluator $evaluator;

    private function __construct(
        private readonly Specification $spec,
        private readonly SearchStrategy $strategy,
        private readonly CheckOptions $options,
    ) {
        $this->evaluator = new TransitionEvaluator();
    }

    public static function bfs(Specification $spec, ?CheckOptions $options = null): self
    {
        return new self($spec, SearchStrategy::Bfs, $options ?? new CheckOptions());
    }

    public static function dfs(Specification $spec, ?CheckOptions $options = null): self
    {
        return new self($spec, SearchStrategy::Dfs, $options ?? new CheckOptions());
    }

    public static function simulate(
        Specification $spec,
        ?int $seed = null,
        int $runs = 100,
        int $maxDepth = 100,
    ): self {
        return new self($spec, SearchStrategy::Simulation, new CheckOptions(maxDepth: $maxDepth, seed: $seed, runs: $runs));
    }

    public function maxDepth(int $maxDepth): self
    {
        return new self($this->spec, $this->strategy, $this->options->withMaxDepth($maxDepth));
    }

    public function maxStates(int $maxStates): self
    {
        return new self($this->spec, $this->strategy, $this->options->withMaxStates($maxStates));
    }

    public function withSeed(int $seed): self
    {
        return new self($this->spec, $this->strategy, $this->options->withSeed($seed));
    }

    public function runs(int $runs): self
    {
        return new self($this->spec, $this->strategy, $this->options->withRuns($runs));
    }

    public function detectMutation(bool $enabled = true): self
    {
        return new self($this->spec, $this->strategy, $this->options->withDetectMutation($enabled));
    }

    public function check(): CheckResult
    {
        return match ($this->strategy) {
            SearchStrategy::Bfs => (new BfsEngine($this->evaluator))->check($this->spec, $this->options),
            SearchStrategy::Dfs => (new DfsEngine($this->evaluator))->check($this->spec, $this->options),
            SearchStrategy::Simulation => (new SimulationEngine($this->evaluator))->check($this->spec, $this->options),
        };
    }

    public function verify(bool $exhaustive = false): CheckResult
    {
        $result = $this->check();

        if ($result->isViolated()) {
            $counterexample = $result->counterexample();
            throw match ($counterexample?->kind) {
                ViolationKind::InvariantViolation => new InvariantViolationException($result),
                ViolationKind::ActionPropertyViolation => new ActionPropertyViolationException($result),
                ViolationKind::Deadlock => new DeadlockException($result),
                ViolationKind::ExecutionError, null => new VerificationFailedException($result),
            };
        }

        if ($exhaustive && $result->status() === CheckStatus::Bounded) {
            throw new VerificationFailedException(
                $result,
                sprintf(
                    'Exhaustive verification requested, but exploration stopped in Bounded state (%d distinct states, max depth %d).',
                    $result->distinctStates(),
                    $result->maxDepthReached(),
                ),
            );
        }

        return $result;
    }

    public function findWitness(\Closure $predicate): WitnessResult
    {
        return (new BfsEngine($this->evaluator))->findWitness($this->spec, $predicate, $this->options);
    }

    /**
     * Deterministically replay a recorded Trace or step list against the Specification.
     *
     * @param Trace|array<int, array<int|string, mixed>> $traceOrSteps
     */
    public function replay(Trace|array $traceOrSteps, mixed $initialState = null): CheckResult
    {
        if ($traceOrSteps instanceof Trace) {
            $startState = $initialState ?? $traceOrSteps->initialState();
            $stepsToRun = array_map(
                static fn(Step $step): array => ['action' => $step->actionName, 'args' => $step->arguments],
                $traceOrSteps->steps(),
            );
        } else {
            if ($initialState !== null) {
                $startState = $initialState;
            } else {
                $inits = $this->spec->initialStates();
                if (count($inits) !== 1) {
                    throw new \InvalidArgumentException(
                        'replay() requires an explicit $initialState when replaying an array unless the specification defines exactly one initial state.',
                    );
                }
                $startState = $inits[0];
            }

            /** @var list<array{action: string, args: list<mixed>}> $stepsToRun */
            $stepsToRun = [];
            foreach ($traceOrSteps as $entry) {
                $actionName = $entry['action'] ?? $entry[0] ?? null;
                $args = $entry['args'] ?? $entry[1] ?? [];
                if (! is_string($actionName) || ! is_array($args)) {
                    throw new \InvalidArgumentException('Each replay step must specify a string action name and array arguments.');
                }
                $stepsToRun[] = ['action' => $actionName, 'args' => array_values($args)];
            }
        }

        $coverage = $this->evaluator->initialCoverage($this->spec);
        /** @var array<string, true> $seenHashes */
        $seenHashes = [];
        $transitionsEvaluated = 0;
        /** @var list<Step> $replayedSteps */
        $replayedSteps = [];

        try {
            $seenHashes[$this->evaluator->viewHash($this->spec, $startState)] = true;
            if (! $this->evaluator->satisfiesConstraints($this->spec, $startState)) {
                throw new \LogicException('Initial state rejected by specification constraint during replay.');
            }

            $failingInvs = $this->evaluator->failingInvariants($this->spec, $startState);
            if ($failingInvs !== []) {
                return new CheckResult(
                    CheckStatus::Violated,
                    new Counterexample(ViolationKind::InvariantViolation, new Trace($startState), $failingInvs),
                    count($seenHashes),
                    $transitionsEvaluated,
                    0,
                    $coverage,
                );
            }
        } catch (\Throwable $e) {
            return $this->evaluator->executionError(
                new Trace($startState),
                $e,
                count($seenHashes),
                $transitionsEvaluated,
                0,
                $coverage,
            );
        }

        $current = $startState;

        foreach ($stepsToRun as $entry) {
            $actionName = $entry['action'];
            $args = $entry['args'];

            try {
                $action = $this->spec->actionByName($actionName);
                if ($action === null) {
                    throw new \InvalidArgumentException(sprintf('Unknown action "%s" during replay.', $actionName));
                }

                if ($action->over !== null) {
                    $bindings = $this->evaluator->resolveBindings($action, $current);
                    if (count($args) !== 1 || ! $this->bindingMatchesDomain($args[0], $bindings)) {
                        throw new \InvalidArgumentException(sprintf('Arguments for action "%s" are outside its declared domain.', $actionName));
                    }
                } elseif ($args !== []) {
                    throw new \InvalidArgumentException(sprintf('Action "%s" does not accept domain arguments.', $actionName));
                }

                if (! $this->evaluator->isEnabled($action, $current, $args)) {
                    throw new \LogicException(sprintf('Action "%s" is disabled in replayed state.', $actionName));
                }
            } catch (\Throwable $e) {
                return $this->evaluator->executionError(
                    new Trace($startState, $replayedSteps),
                    $e,
                    count($seenHashes),
                    $transitionsEvaluated,
                    count($replayedSteps),
                    $coverage,
                );
            }

            $coverage[$actionName]++;

            try {
                $next = $this->evaluator->invokeTransition($action, $current, $args, $this->options->detectMutation);
            } catch (\Throwable $e) {
                $replayedSteps[] = new Step($actionName, $args, $current, null, failed: true);

                return $this->evaluator->executionError(
                    new Trace($startState, $replayedSteps),
                    $e,
                    count($seenHashes),
                    $transitionsEvaluated,
                    count($replayedSteps),
                    $coverage,
                );
            }

            $step = new Step($actionName, $args, $current, $next);
            $replayedSteps[] = $step;

            try {
                if (! $this->evaluator->satisfiesConstraints($this->spec, $next)) {
                    throw new \LogicException(sprintf('State constraint rejected successor of "%s" during replay.', $actionName));
                }

                $transitionsEvaluated++;
                $seenHashes[$this->evaluator->viewHash($this->spec, $next)] = true;

                $failingProps = $this->evaluator->failingActionProperties($this->spec, $current, $next, $actionName, $args);
                if ($failingProps !== []) {
                    return new CheckResult(
                        CheckStatus::Violated,
                        new Counterexample(ViolationKind::ActionPropertyViolation, new Trace($startState, $replayedSteps), $failingProps),
                        count($seenHashes),
                        $transitionsEvaluated,
                        count($replayedSteps),
                        $coverage,
                    );
                }

                $failingInvs = $this->evaluator->failingInvariants($this->spec, $next);
                if ($failingInvs !== []) {
                    return new CheckResult(
                        CheckStatus::Violated,
                        new Counterexample(ViolationKind::InvariantViolation, new Trace($startState, $replayedSteps), $failingInvs),
                        count($seenHashes),
                        $transitionsEvaluated,
                        count($replayedSteps),
                        $coverage,
                    );
                }
            } catch (\Throwable $e) {
                return $this->evaluator->executionError(
                    new Trace($startState, $replayedSteps),
                    $e,
                    count($seenHashes),
                    $transitionsEvaluated,
                    count($replayedSteps),
                    $coverage,
                );
            }

            $current = $next;
        }

        return new CheckResult(
            CheckStatus::Verified,
            null,
            count($seenHashes),
            $transitionsEvaluated,
            count($replayedSteps),
            $coverage,
        );
    }

    /**
     * @param list<list<mixed>> $bindings
     */
    private function bindingMatchesDomain(mixed $arg, array $bindings): bool
    {
        $hasher = $this->evaluator->hasher();
        $argHash = $hasher->hash($arg);
        foreach ($bindings as $binding) {
            if (array_key_exists(0, $binding) && $hasher->hash($binding[0]) === $argHash) {
                return true;
            }
        }

        return false;
    }
}
