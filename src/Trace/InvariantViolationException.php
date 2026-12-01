<?php

declare(strict_types=1);

namespace TlaPlusPhp\Trace;

/**
 * Thrown when an invariant evaluates to false during model checking.
 * Carries the full execution path trace for counterexample reporting.
 */
final class InvariantViolationException extends \RuntimeException
{
    /**
     * @param string[] $failingInvariants
     */
    public function __construct(
        private readonly array $failingInvariants,
        private readonly ExecutionTrace $trace,
        int $code = 0,
        ?\Throwable $previous = null,
    ) {
        $message = sprintf(
            'Invariant violation detected: %s',
            implode(', ', $failingInvariants),
        );

        parent::__construct($message, $code, $previous);
    }

    /**
     * @return string[]
     */
    public function getFailingInvariants(): array
    {
        return $this->failingInvariants;
    }

    public function getTraceObject(): ExecutionTrace
    {
        return $this->trace;
    }
}
