<?php

declare(strict_types=1);

namespace TlaPlusPhp\Exception;

final class InvariantViolationException extends VerificationFailedException
{
    /**
     * @return list<string>
     */
    public function getFailingInvariants(): array
    {
        $counterexample = $this->counterexample();

        return $counterexample !== null ? $counterexample->violatedProperties : [];
    }
}
