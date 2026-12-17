<?php

declare(strict_types=1);

namespace TlaPlusPhp\Engine\Internal;

use TlaPlusPhp\Engine\CheckOptions;
use TlaPlusPhp\Engine\CheckResult;
use TlaPlusPhp\Specification\Specification;

/**
 * Depth-first model-checking exploration engine.
 *
 * @internal
 */
final class DfsEngine
{
    public function __construct(
        private readonly TransitionEvaluator $evaluator = new TransitionEvaluator(),
    ) {}

    public function check(Specification $spec, CheckOptions $options): CheckResult
    {
        return $this->evaluator->exploreSafety($spec, $options, depthFirst: true);
    }
}
