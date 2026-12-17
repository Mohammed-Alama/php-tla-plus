<?php

declare(strict_types=1);

namespace TlaPlusPhp\Engine;

use TlaPlusPhp\Trace\Counterexample;

/**
 * Structured outcome of a ModelChecker run, including coverage metrics and optional Counterexample.
 */
final readonly class CheckResult
{
    /**
     * @param array<string, int> $actionCoverage
     */
    public function __construct(
        private CheckStatus $status,
        private ?Counterexample $counterexample,
        private int $distinctStates,
        private int $transitionsEvaluated,
        private int $maxDepthReached,
        private array $actionCoverage,
        private ?int $seed = null,
    ) {}

    public function status(): CheckStatus
    {
        return $this->status;
    }

    public function passed(): bool
    {
        return $this->status !== CheckStatus::Violated;
    }

    public function isExhaustive(): bool
    {
        return $this->status === CheckStatus::Verified;
    }

    public function isViolated(): bool
    {
        return $this->status === CheckStatus::Violated;
    }

    public function counterexample(): ?Counterexample
    {
        return $this->counterexample;
    }

    public function distinctStates(): int
    {
        return $this->distinctStates;
    }

    public function transitionsEvaluated(): int
    {
        return $this->transitionsEvaluated;
    }

    public function maxDepthReached(): int
    {
        return $this->maxDepthReached;
    }

    /**
     * @return array<string, int>
     */
    public function actionCoverage(): array
    {
        return $this->actionCoverage;
    }

    /**
     * @return list<string>
     */
    public function unfiredActions(): array
    {
        $unfired = [];
        foreach ($this->actionCoverage as $action => $count) {
            if ($count === 0) {
                $unfired[] = $action;
            }
        }

        return $unfired;
    }

    public function seed(): ?int
    {
        return $this->seed;
    }
}
