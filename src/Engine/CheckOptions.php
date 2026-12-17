<?php

declare(strict_types=1);

namespace TlaPlusPhp\Engine;

/**
 * Immutable configuration options controlling model-checking exploration bounds and checks.
 */
final readonly class CheckOptions
{
    public function __construct(
        public int $maxDepth = 100,
        public int $maxStates = 100_000,
        public ?int $seed = null,
        public int $runs = 100,
        public bool $detectMutation = true,
    ) {
        if ($maxDepth < 0) {
            throw new \InvalidArgumentException(sprintf('maxDepth must be >= 0, got %d.', $maxDepth));
        }

        if ($maxStates < 1) {
            throw new \InvalidArgumentException(sprintf('maxStates must be >= 1, got %d.', $maxStates));
        }

        if ($runs < 1) {
            throw new \InvalidArgumentException(sprintf('runs must be >= 1, got %d.', $runs));
        }
    }

    public function withMaxDepth(int $maxDepth): self
    {
        return new self($maxDepth, $this->maxStates, $this->seed, $this->runs, $this->detectMutation);
    }

    public function withMaxStates(int $maxStates): self
    {
        return new self($this->maxDepth, $maxStates, $this->seed, $this->runs, $this->detectMutation);
    }

    public function withSeed(?int $seed): self
    {
        return new self($this->maxDepth, $this->maxStates, $seed, $this->runs, $this->detectMutation);
    }

    public function withRuns(int $runs): self
    {
        return new self($this->maxDepth, $this->maxStates, $this->seed, $runs, $this->detectMutation);
    }

    public function withDetectMutation(bool $detectMutation): self
    {
        return new self($this->maxDepth, $this->maxStates, $this->seed, $this->runs, $detectMutation);
    }
}
