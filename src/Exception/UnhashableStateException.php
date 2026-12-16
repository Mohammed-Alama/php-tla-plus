<?php

declare(strict_types=1);

namespace TlaPlusPhp\Exception;

/**
 * Thrown when a state contains circular references, unhashable PHP values
 * (such as closures or resources), or exceeds the configured nesting depth.
 */
final class UnhashableStateException extends \RuntimeException implements TlaException
{
    public static function circularReference(string $className): self
    {
        return new self(sprintf('Cannot hash state containing circular object reference of type "%s".', $className));
    }

    public static function unsupportedType(string $type): self
    {
        return new self(sprintf('Cannot hash state containing unsupported value of type "%s".', $type));
    }

    public static function depthLimitExceeded(int $depthLimit): self
    {
        return new self(sprintf('Cannot hash state exceeding maximum nesting depth of %d.', $depthLimit));
    }
}
