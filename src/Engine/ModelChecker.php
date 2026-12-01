<?php

declare(strict_types=1);

namespace TlaPlusPhp\Engine;

use TlaPlusPhp\Support\StateHasher;
use TlaPlusPhp\Trace\ExecutionTrace;
use TlaPlusPhp\Trace\TracePrinter;

/**
 * The main model-checker orchestrator.
 *
 * Registers actions and invariants, evaluates invariants against states, and
 * halts execution by throwing an InvariantViolationException (carrying the full
 * execution trace) whenever an invariant returns false.
 */
final class ModelChecker
{
    /**
     * @param array<string, callable(mixed, ...array<mixed>): mixed> $actions
     * @param array<string, \Closure(mixed): bool> $invariants
     */
    public function __construct(
        private readonly StateHasher $hasher,
        private readonly array $actions = [],
        private readonly array $invariants = [],
    ) {}

    public function registerAction(string $name, callable $action): void
    {
        $this->actions[$name] = $action;
    }

    public function registerInvariant(string $name, \Closure $invariant): void
    {
        $this->invariants[$name] = $invariant;
    }

    /**
     * Evaluate all registered invariants against a state.
     *
     * @return array<string, bool> mapping invariant name to pass/fail result
     */
    public function evaluateInvariants(mixed $state): array
    {
        $results = [];

        foreach ($this->invariants as $name => $invariant) {
            $results[$name] = (bool) $invariant($state);
        }

        return $results;
    }

    /**
     * @return string[] names of failing invariants
     */
    public function failingInvariants(mixed $state): array
    {
        return array_keys(array_filter($this->evaluateInvariants($state), fn (bool $passed): bool => ! $passed));
    }

    public function hasInvariants(): bool
    {
        return [] !== $this->invariants;
    }

    public function hashState(mixed $state): string
    {
        return $this->hasher->hash($state);
    }

    public function getActionNames(): array
    {
        return array_keys($this->actions);
    }

    public function invokeAction(string $name, mixed $state, mixed ...$arguments): mixed
    {
        if (! array_key_exists($name, $this->actions)) {
            throw new \InvalidArgumentException(sprintf('Unknown action "%s".', $name));
        }

        return ($this->actions[$name])($state, ...$arguments);
    }

    public function createTrace(): ExecutionTrace
    {
        return new ExecutionTrace();
    }

    public function printTrace(ExecutionTrace $trace): string
    {
        return (new TracePrinter())->print($trace);
    }
}
