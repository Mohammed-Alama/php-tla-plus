<?php

declare(strict_types=1);

namespace TlaPlusPhp\Engine\Internal;

use TlaPlusPhp\Engine\CheckOptions;
use TlaPlusPhp\Engine\CheckResult;
use TlaPlusPhp\Engine\CheckStatus;
use TlaPlusPhp\Engine\WitnessResult;
use TlaPlusPhp\Specification\Specification;
use TlaPlusPhp\Trace\Step;
use TlaPlusPhp\Trace\Trace;

/**
 * Exhaustive breadth-first model-checking and shortest-witness search engine.
 *
 * @internal
 */
final class BfsEngine
{
    public function __construct(
        private readonly TransitionEvaluator $evaluator = new TransitionEvaluator(),
    ) {}

    public function check(Specification $spec, CheckOptions $options): CheckResult
    {
        return $this->evaluator->exploreSafety($spec, $options, depthFirst: false);
    }

    public function findWitness(Specification $spec, \Closure $predicate, CheckOptions $options): WitnessResult
    {
        $this->evaluator->assertHasInitialStates($spec);

        /** @var array<string, true> $visited */
        $visited = [];
        /** @var array<string, array{parent: string|null, step: Step|null, state: mixed}> $parents */
        $parents = [];
        /** @var \SplQueue<array{state: mixed, hash: string, depth: int}> $queue */
        $queue = new \SplQueue();
        $limitReached = false;
        $maxDepthReached = 0;

        foreach ($spec->initialStates() as $initialState) {
            if (! $this->evaluator->satisfiesConstraints($spec, $initialState)) {
                continue;
            }

            $hash = $this->evaluator->viewHash($spec, $initialState);
            if (! isset($visited[$hash])) {
                if (count($visited) >= $options->maxStates) {
                    $limitReached = true;
                    break;
                }

                $visited[$hash] = true;
                $parents[$hash] = ['parent' => null, 'step' => null, 'state' => $initialState];
                $queue->enqueue(['state' => $initialState, 'hash' => $hash, 'depth' => 0]);
            }

            if ((bool) $predicate($initialState)) {
                return new WitnessResult(true, CheckStatus::Verified, new Trace($initialState), count($visited), 0);
            }
        }

        while (! $queue->isEmpty()) {
            /** @var array{state: mixed, hash: string, depth: int} $node */
            $node = $queue->dequeue();
            $current = $node['state'];
            $currentHash = $node['hash'];
            $depth = $node['depth'];

            if ($depth >= $options->maxDepth) {
                $limitReached = true;
                continue;
            }

            foreach ($spec->actions() as $action) {
                foreach ($this->evaluator->resolveBindings($action, $current) as $args) {
                    if (! $this->evaluator->isEnabled($action, $current, $args)) {
                        continue;
                    }

                    $next = $this->evaluator->invokeTransition($action, $current, $args, $options->detectMutation);
                    if (! $this->evaluator->satisfiesConstraints($spec, $next)) {
                        continue;
                    }

                    $nextHash = $this->evaluator->viewHash($spec, $next);
                    $isVisited = isset($visited[$nextHash]);

                    if (! $isVisited) {
                        if (count($visited) >= $options->maxStates) {
                            $limitReached = true;
                            continue;
                        }

                        $step = new Step($action->name, $args, $current, $next);
                        $visited[$nextHash] = true;
                        $parents[$nextHash] = ['parent' => $currentHash, 'step' => $step, 'state' => $next];
                        $nextDepth = $depth + 1;
                        $maxDepthReached = max($maxDepthReached, $nextDepth);

                        if ((bool) $predicate($next)) {
                            return new WitnessResult(
                                true,
                                CheckStatus::Verified,
                                $this->evaluator->reconstructTrace($parents, $nextHash),
                                count($visited),
                                $maxDepthReached,
                            );
                        }

                        $queue->enqueue(['state' => $next, 'hash' => $nextHash, 'depth' => $nextDepth]);
                    } elseif ($spec->hasCustomView() && (bool) $predicate($next)) {
                        $step = new Step($action->name, $args, $current, $next);

                        return new WitnessResult(
                            true,
                            CheckStatus::Verified,
                            $this->evaluator->reconstructTrace($parents, $currentHash, $step),
                            count($visited),
                            max($maxDepthReached, $depth + 1),
                        );
                    }
                }
            }
        }

        return new WitnessResult(
            false,
            $limitReached ? CheckStatus::Bounded : CheckStatus::Verified,
            null,
            count($visited),
            $maxDepthReached,
        );
    }
}
