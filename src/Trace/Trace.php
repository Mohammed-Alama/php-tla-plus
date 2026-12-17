<?php

declare(strict_types=1);

namespace TlaPlusPhp\Trace;

/**
 * Linear execution path from an initial state through a sequence of Steps.
 */
final readonly class Trace
{
    /** @var list<Step> */
    private array $steps;

    /**
     * @param array<int, Step> $steps
     */
    public function __construct(
        private mixed $initialState,
        array $steps = [],
    ) {
        $this->steps = array_values($steps);
    }

    public function initialState(): mixed
    {
        return $this->initialState;
    }

    /**
     * @return list<Step>
     */
    public function steps(): array
    {
        return $this->steps;
    }

    public function finalState(): mixed
    {
        $states = $this->states();

        return $states[count($states) - 1];
    }

    public function stepCount(): int
    {
        return count($this->steps);
    }

    public function stateCount(): int
    {
        return count($this->states());
    }

    /**
     * @return non-empty-list<mixed>
     */
    public function states(): array
    {
        $states = [$this->initialState];
        foreach ($this->steps as $step) {
            if (! $step->failed) {
                $states[] = $step->toState;
            }
        }

        return $states;
    }
}
