<?php

declare(strict_types=1);

namespace TlaPlusPhp\Exception;

use TlaPlusPhp\Engine\CheckResult;
use TlaPlusPhp\Trace\Counterexample;
use TlaPlusPhp\Trace\TracePrinter;

/**
 * Base exception thrown by ModelChecker::verify() when verification fails
 * or an exhaustive check stops in a Bounded state.
 */
class VerificationFailedException extends \RuntimeException implements TlaException
{
    public function __construct(
        private readonly CheckResult $result,
        string $message = '',
        ?\Throwable $previous = null,
    ) {
        $counterexample = $result->counterexample();
        if ($message === '' && $counterexample !== null) {
            $message = $counterexample->summary() . "\n" . (new TracePrinter())->printCounterexample($counterexample);
        } elseif ($message === '') {
            $message = sprintf('Verification failed with status "%s".', $result->status()->value);
        }

        parent::__construct($message, 0, $previous ?? $counterexample?->exception);
    }

    public function result(): CheckResult
    {
        return $this->result;
    }

    public function counterexample(): ?Counterexample
    {
        return $this->result->counterexample();
    }
}
