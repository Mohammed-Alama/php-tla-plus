<?php

declare(strict_types=1);

namespace TlaPlusPhp\Trace;

/**
 * Records every initial state configuration and subsequent step execution
 * (action name, arguments, and state mutations).
 */
final class ExecutionTrace
{
    /**
     * @var array<int, array{state: mixed, hash: string}>
     */
    private array $states = [];

    /**
     * @var array<int, array{action: string|null, from: mixed, to: mixed|null, exception: \Throwable|null}>
     */
    private array $steps = [];

    /**
     * @var array<int, array{action: string|null, state: mixed}>
     */
    private array $cycles = [];

    public function recordInitial(mixed $state): void
    {
        $this->states[] = ['state' => $state, 'hash' => spl_object_id($state) ?? serialize($state)];
    }

    public function recordStep(string $actionName, mixed $fromState, mixed $toState, ?\Throwable $exception = null): void
    {
        $this->steps[] = [
            'action' => $actionName,
            'from' => $fromState,
            'to' => $toState,
            'exception' => $exception,
        ];

        if ($toState !== null) {
            $this->states[] = ['state' => $toState, 'hash' => spl_object_id($toState) ?? serialize($toState)];
        }
    }

    public function recordCycle(string $actionName, mixed $state): void
    {
        $this->cycles[] = ['action' => $actionName, 'state' => $state];
    }

    /**
     * @return array<int, array{state: mixed, hash: string}>
     */
    public function getStates(): array
    {
        return $this->states;
    }

    /**
     * @return array<int, array{action: string|null, from: mixed, to: mixed|null, exception: \Throwable|null}>
     */
    public function getSteps(): array
    {
        return $this->steps;
    }

    /**
     * @return array<int, array{action: string|null, state: mixed}>
     */
    public function getCycles(): array
    {
        return $this->cycles;
    }

    public function stepCount(): int
    {
        return count($this->steps);
    }

    public function stateCount(): int
    {
        return count($this->states);
    }
}
