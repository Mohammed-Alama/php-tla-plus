<?php

declare(strict_types=1);

namespace TlaPlusPhp\Specification;

/**
 * Immutable definition of a named guarded, optionally parameterized action.
 */
final readonly class ActionDefinition
{
    /**
     * @param array<mixed>|\Closure|null $over
     */
    public function __construct(
        public string $name,
        public \Closure $transition,
        public ?\Closure $guard = null,
        public array|\Closure|null $over = null,
    ) {}
}
