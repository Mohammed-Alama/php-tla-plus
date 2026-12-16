<?php

declare(strict_types=1);

namespace TlaPlusPhp\Exception;

/**
 * Thrown when an action transition mutates its input state object in place,
 * violating TLA+ state immutability.
 */
final class StateMutationException extends \LogicException implements TlaException
{
    public static function forAction(string $actionName): self
    {
        return new self(sprintf(
            'Action "%s" mutated its input state in place. Transitions must return a new state without mutating the current state.',
            $actionName,
        ));
    }
}
