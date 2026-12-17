<?php

declare(strict_types=1);

namespace TlaPlusPhp\Engine\Internal;

use TlaPlusPhp\Engine\CheckOptions;
use TlaPlusPhp\Engine\CheckResult;
use TlaPlusPhp\Engine\CheckStatus;
use TlaPlusPhp\Engine\SeededRandomizer;
use TlaPlusPhp\Specification\Specification;
use TlaPlusPhp\Trace\Counterexample;
use TlaPlusPhp\Trace\Step;
use TlaPlusPhp\Trace\Trace;
use TlaPlusPhp\Trace\ViolationKind;

/**
 * Deterministic seeded random-walk simulation engine for large state spaces.
 *
 * @internal
 */
final class SimulationEngine
{
    public function __construct(
        private readonly TransitionEvaluator $evaluator = new TransitionEvaluator(),
    ) {}

    public function check(Specification $spec, CheckOptions $options): CheckResult
    {
        $this->evaluator->assertHasInitialStates($spec);

        $seed = $options->seed ?? random_int(0, 2_147_483_647);
        $randomizer = new SeededRandomizer($seed);
        $resolvedSeed = $randomizer->getSeed();

        $coverage = $this->evaluator->initialCoverage($spec);
        /** @var array<string, true> $seenHashes */
        $seenHashes = [];
        $transitionsEvaluated = 0;
        $maxDepthReached = 0;

        /** @var list<mixed> $validInitialStates */
        $validInitialStates = [];
        foreach ($spec->initialStates() as $initialState) {
            try {
                if (! $this->evaluator->satisfiesConstraints($spec, $initialState)) {
                    continue;
                }

                $hash = $this->evaluator->viewHash($spec, $initialState);
                $seenHashes[$hash] = true;

                $failingInvs = $this->evaluator->failingInvariants($spec, $initialState);
                if ($failingInvs !== []) {
                    return new CheckResult(
                        CheckStatus::Violated,
                        new Counterexample(ViolationKind::InvariantViolation, new Trace($initialState), $failingInvs, seed: $resolvedSeed),
                        count($seenHashes),
                        $transitionsEvaluated,
                        $maxDepthReached,
                        $coverage,
                        $resolvedSeed,
                    );
                }

                $validInitialStates[] = $initialState;
            } catch (\Throwable $e) {
                return $this->evaluator->executionError(
                    new Trace($initialState),
                    $e,
                    count($seenHashes),
                    $transitionsEvaluated,
                    $maxDepthReached,
                    $coverage,
                    $resolvedSeed,
                );
            }
        }

        if ($validInitialStates === []) {
            return new CheckResult(
                CheckStatus::Bounded,
                null,
                count($seenHashes),
                $transitionsEvaluated,
                $maxDepthReached,
                $coverage,
                $resolvedSeed,
            );
        }

        for ($run = 0; $run < $options->runs; $run++) {
            $initialState = count($validInitialStates) === 1
                ? $validInitialStates[0]
                : $randomizer->pick($validInitialStates);

            $current = $initialState;
            /** @var list<Step> $runSteps */
            $runSteps = [];

            for ($depth = 0; $depth < $options->maxDepth; $depth++) {
                $enabledCount = 0;
                /** @var list<array{action: string, args: list<mixed>, next: mixed}> $candidates */
                $candidates = [];

                foreach ($spec->actions() as $action) {
                    try {
                        $bindings = $this->evaluator->resolveBindings($action, $current);
                    } catch (\Throwable $e) {
                        return $this->evaluator->executionError(
                            new Trace($initialState, $runSteps),
                            $e,
                            count($seenHashes),
                            $transitionsEvaluated,
                            $maxDepthReached,
                            $coverage,
                            $resolvedSeed,
                        );
                    }

                    foreach ($bindings as $args) {
                        try {
                            if (! $this->evaluator->isEnabled($action, $current, $args)) {
                                continue;
                            }
                        } catch (\Throwable $e) {
                            return $this->evaluator->executionError(
                                new Trace($initialState, $runSteps),
                                $e,
                                count($seenHashes),
                                $transitionsEvaluated,
                                $maxDepthReached,
                                $coverage,
                                $resolvedSeed,
                            );
                        }

                        $enabledCount++;

                        try {
                            $next = $this->evaluator->invokeTransition($action, $current, $args, $options->detectMutation);
                        } catch (\Throwable $e) {
                            $failedTrace = new Trace($initialState, [...$runSteps, new Step($action->name, $args, $current, null, failed: true)]);

                            return $this->evaluator->executionError(
                                $failedTrace,
                                $e,
                                count($seenHashes),
                                $transitionsEvaluated,
                                $maxDepthReached,
                                $coverage,
                                $resolvedSeed,
                            );
                        }

                        try {
                            if ($this->evaluator->satisfiesConstraints($spec, $next)) {
                                $candidates[] = ['action' => $action->name, 'args' => $args, 'next' => $next];
                            }
                        } catch (\Throwable $e) {
                            $failedTrace = new Trace($initialState, [...$runSteps, new Step($action->name, $args, $current, $next)]);

                            return $this->evaluator->executionError(
                                $failedTrace,
                                $e,
                                count($seenHashes),
                                $transitionsEvaluated,
                                $maxDepthReached,
                                $coverage,
                                $resolvedSeed,
                            );
                        }
                    }
                }

                if ($enabledCount === 0) {
                    if (! $spec->allowsDeadlock()) {
                        try {
                            if (! $this->evaluator->isTerminal($spec, $current)) {
                                return new CheckResult(
                                    CheckStatus::Violated,
                                    new Counterexample(ViolationKind::Deadlock, new Trace($initialState, $runSteps), seed: $resolvedSeed),
                                    count($seenHashes),
                                    $transitionsEvaluated,
                                    $maxDepthReached,
                                    $coverage,
                                    $resolvedSeed,
                                );
                            }
                        } catch (\Throwable $e) {
                            return $this->evaluator->executionError(
                                new Trace($initialState, $runSteps),
                                $e,
                                count($seenHashes),
                                $transitionsEvaluated,
                                $maxDepthReached,
                                $coverage,
                                $resolvedSeed,
                            );
                        }
                    }
                    break;
                }

                if ($candidates === []) {
                    break;
                }

                $chosen = $randomizer->pick($candidates);
                $coverage[$chosen['action']]++;
                $transitionsEvaluated++;

                $step = new Step($chosen['action'], $chosen['args'], $current, $chosen['next']);
                $runSteps[] = $step;
                $maxDepthReached = max($maxDepthReached, $depth + 1);

                try {
                    $seenHashes[$this->evaluator->viewHash($spec, $chosen['next'])] = true;

                    $failingProps = $this->evaluator->failingActionProperties(
                        $spec,
                        $current,
                        $chosen['next'],
                        $chosen['action'],
                        $chosen['args'],
                    );
                    if ($failingProps !== []) {
                        return new CheckResult(
                            CheckStatus::Violated,
                            new Counterexample(ViolationKind::ActionPropertyViolation, new Trace($initialState, $runSteps), $failingProps, seed: $resolvedSeed),
                            count($seenHashes),
                            $transitionsEvaluated,
                            $maxDepthReached,
                            $coverage,
                            $resolvedSeed,
                        );
                    }

                    $failingInvs = $this->evaluator->failingInvariants($spec, $chosen['next']);
                    if ($failingInvs !== []) {
                        return new CheckResult(
                            CheckStatus::Violated,
                            new Counterexample(ViolationKind::InvariantViolation, new Trace($initialState, $runSteps), $failingInvs, seed: $resolvedSeed),
                            count($seenHashes),
                            $transitionsEvaluated,
                            $maxDepthReached,
                            $coverage,
                            $resolvedSeed,
                        );
                    }
                } catch (\Throwable $e) {
                    return $this->evaluator->executionError(
                        new Trace($initialState, $runSteps),
                        $e,
                        count($seenHashes),
                        $transitionsEvaluated,
                        $maxDepthReached,
                        $coverage,
                        $resolvedSeed,
                    );
                }

                $current = $chosen['next'];
            }
        }

        return new CheckResult(
            CheckStatus::Bounded,
            null,
            count($seenHashes),
            $transitionsEvaluated,
            $maxDepthReached,
            $coverage,
            $resolvedSeed,
        );
    }
}
