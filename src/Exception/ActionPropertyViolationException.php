<?php

declare(strict_types=1);

namespace TlaPlusPhp\Exception;

final class ActionPropertyViolationException extends VerificationFailedException
{
    /**
     * @return list<string>
     */
    public function getFailingProperties(): array
    {
        $counterexample = $this->counterexample();

        return $counterexample !== null ? $counterexample->violatedProperties : [];
    }
}
