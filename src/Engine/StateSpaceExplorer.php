<?php

declare(strict_types=1);

namespace TlaPlusPhp\Engine;

use TlaPlusPhp\Trace\ExecutionTrace;
use TlaPlusPhp\Trace\InvariantViolationException;

/**
 * Execution engine that runs random or sequenced transitions up to a max depth.
 *
 * Tracks previously visited states via strict hashing to prevent infinite cycles
 * (state deduplication), and halts immediately on any invariant violation.
 */
final class StateSpaceExplorer
{
    public function __construct(
        private readonly ModelChecker $modelChecker,
        private readonly SeededRandomizer $randomizer,
        private readonly int $maxDepth = 100,
    ) {}

    /**
     * Run the state-space exploration from an initial state.
     *
     * @param callable(mixed): void $onStep  callback invoked after every transition
     * @param array<string, mixed>    $defaultArgs default arguments passed to actions
     *
     * @throws InvariantViolationException when an invariant fails
     */
    public function explore(mixed $initialState, ?callable $onStep = null, array $defaultArgs = []): ExecutionTrace
    {
        $trace = $this->modelChecker->createTrace();
        $trace->recordInitial($initialState);

        $this->evaluateAndAssert($initialState, $trace);

        $visited = [$this->modelChecker->hashState($initialState) => true];
        $current = $initialState;

        for ($depth = 0; $depth < $this->maxDepth; $depth++) {
            $actionNames = $this->modelChecker->getActionNames();

            if ([] === $actionNames) {
                break;
            }

            $actionName = $this->randomizer->pick($actionNames);

            try {
                $next = $this->modelChecker->invokeAction(
                    $actionName,
                    $current,
                    ...$this->resolveArgs($actionName, $defaultArgs),
                );
            } catch (\Throwable $e) {
                $trace->recordStep($actionName, $current, null, $e);
                throw $e;
            }

            $trace->recordStep($actionName, $current, $next);

            $hash = $this->modelChecker->hashState($next);

            if (isset($visited[$hash])) {
                // Cycle detected — state already visited; stop exploring this path.
                $trace->recordCycle($actionName, $next);
                break;
            }

            $visited[$hash] = true;
            $current = $next;

            $this->evaluateAndAssert($current, $trace);

            if ($onStep !== null) {
                $onStep($current, $trace);
            }
        }

        return $trace;
    }

    /**
     * Run a predetermined sequence of (action, args) pairs.
     */
    public function runSequence(mixed $initialState, array $sequence, ?callable $onStep = null): ExecutionTrace
    {
        $trace = $this->modelChecker->createTrace();
        $trace->recordInitial($initialState);

        $this->evaluateAndAssert($initialState, $trace);

        $current = $initialState;

        foreach ($sequence as $step) {
            $actionName = $step['action'] ?? $step[0] ?? null;
            $arguments = $step['args'] ?? $step[1] ?? [];

            if ($actionName === null) {
                throw new \InvalidArgumentException('Each sequence step must specify an action.');
            }

            $next = $this->modelChecker->invokeAction($actionName, $current, ...$arguments);

            $trace->recordStep($actionName, $current, $next);

            $current = $next;

            $this->evaluateAndAssert($current, $trace);

            if ($onStep !== null) {
                $onStep($current, $trace);
            }
        }

        return $trace;
    }

    private function evaluateAndAssert(mixed $state, ExecutionTrace $trace): void
    {
        $failing = $this->modelChecker->failingInvariants($state);

        if ([] !== $failing) {
            throw new InvariantViolationException($failing, $trace);
        }
    }

    /**
     * Resolve per-action arguments, merging defaults with action-specific overrides.
     *
     * @return array<int, mixed>
     */
    private function resolveArgs(string $actionName, array $defaultArgs): array
    {
        $args = $defaultArgs;

        if (isset($defaultArgs[$actionName]) && \is_array($defaultArgs[$actionName])) {
            $args = $defaultArgs[$actionName];
        }

        return array_values($args);
    }
}
