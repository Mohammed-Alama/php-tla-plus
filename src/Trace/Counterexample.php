<?php

declare(strict_types=1);

namespace TlaPlusPhp\Trace;

/**
 * Witnessing Trace paired with the exact verification failure reason.
 */
final readonly class Counterexample
{
    /** @var list<string> */
    public array $violatedProperties;

    /**
     * @param array<int, string> $violatedProperties
     */
    public function __construct(
        public ViolationKind $kind,
        public Trace $trace,
        array $violatedProperties = [],
        public ?\Throwable $exception = null,
        public ?int $seed = null,
    ) {
        $this->violatedProperties = array_values($violatedProperties);
    }

    public function exception(): ?\Throwable
    {
        return $this->exception;
    }

    public function summary(): string
    {
        return match ($this->kind) {
            ViolationKind::InvariantViolation => sprintf(
                'Invariant violation (%s) after %d step(s)',
                implode(', ', $this->violatedProperties),
                $this->trace->stepCount(),
            ),
            ViolationKind::ActionPropertyViolation => sprintf(
                'Action property violation (%s) at step %d',
                implode(', ', $this->violatedProperties),
                $this->trace->stepCount(),
            ),
            ViolationKind::Deadlock => sprintf(
                'Deadlock reached after %d step(s): no action is enabled in non-terminal state',
                $this->trace->stepCount(),
            ),
            ViolationKind::ExecutionError => sprintf(
                'Execution error (%s: %s) at step %d',
                $this->exception !== null ? $this->exception::class : 'Throwable',
                $this->exception?->getMessage() ?? 'unknown error',
                $this->trace->stepCount(),
            ),
        };
    }
}
