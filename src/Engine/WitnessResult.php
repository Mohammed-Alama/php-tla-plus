<?php

declare(strict_types=1);

namespace TlaPlusPhp\Engine;

use TlaPlusPhp\Trace\Trace;

/**
 * Result of searching for a reachable state satisfying a target predicate.
 */
final readonly class WitnessResult
{
    public function __construct(
        private bool $found,
        private CheckStatus $status,
        private ?Trace $trace,
        private int $distinctStates,
        private int $maxDepthReached,
    ) {}

    public function found(): bool
    {
        return $this->found;
    }

    public function status(): CheckStatus
    {
        return $this->status;
    }

    public function trace(): ?Trace
    {
        return $this->trace;
    }

    public function distinctStates(): int
    {
        return $this->distinctStates;
    }

    public function maxDepthReached(): int
    {
        return $this->maxDepthReached;
    }
}
