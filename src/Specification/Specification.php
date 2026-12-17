<?php

declare(strict_types=1);

namespace TlaPlusPhp\Specification;

/**
 * Immutable fluent builder declaring a formal system specification:
 * initial states, guarded/parameterized actions, invariants, two-state action
 * properties, state constraints, state view, and deadlock configuration.
 */
final class Specification
{
    /** @var list<mixed> */
    private array $initialStates = [];

    /** @var array<string, ActionDefinition> */
    private array $actions = [];

    /** @var array<string, \Closure> */
    private array $invariants = [];

    /** @var array<string, \Closure> */
    private array $actionProperties = [];

    /** @var array<string, \Closure> */
    private array $constraints = [];

    private ?\Closure $viewProjector = null;

    private bool $allowDeadlock = false;

    /** @var list<\Closure> */
    private array $terminalPredicates = [];

    private function __construct() {}

    public static function define(): self
    {
        return new self();
    }

    public function init(mixed $state): self
    {
        $clone = clone $this;
        $clone->initialStates[] = $state;

        return $clone;
    }

    /**
     * @param iterable<mixed> $states
     */
    public function initStates(iterable $states): self
    {
        $clone = clone $this;
        foreach ($states as $state) {
            $clone->initialStates[] = $state;
        }

        return $clone;
    }

    /**
     * @param array<mixed>|\Closure|null $over
     */
    public function action(
        string $name,
        \Closure $transition,
        ?\Closure $guard = null,
        array|\Closure|null $over = null,
    ): self {
        $this->assertValidUniqueName($name, $this->actions, 'action');

        $clone = clone $this;
        $clone->actions[$name] = new ActionDefinition($name, $transition, $guard, $over);

        return $clone;
    }

    public function invariant(string $name, \Closure $predicate): self
    {
        $this->assertValidUniqueName($name, $this->invariants, 'invariant');

        $clone = clone $this;
        $clone->invariants[$name] = $predicate;

        return $clone;
    }

    public function actionProperty(string $name, \Closure $predicate): self
    {
        $this->assertValidUniqueName($name, $this->actionProperties, 'action property');

        $clone = clone $this;
        $clone->actionProperties[$name] = $predicate;

        return $clone;
    }

    public function constraint(string $name, \Closure $predicate): self
    {
        $this->assertValidUniqueName($name, $this->constraints, 'constraint');

        $clone = clone $this;
        $clone->constraints[$name] = $predicate;

        return $clone;
    }

    public function view(\Closure $projector): self
    {
        $clone = clone $this;
        $clone->viewProjector = $projector;

        return $clone;
    }

    public function allowDeadlock(bool $allow = true): self
    {
        $clone = clone $this;
        $clone->allowDeadlock = $allow;

        return $clone;
    }

    public function terminal(\Closure $predicate): self
    {
        $clone = clone $this;
        $clone->terminalPredicates[] = $predicate;

        return $clone;
    }

    /**
     * @return list<mixed>
     */
    public function initialStates(): array
    {
        return $this->initialStates;
    }

    /**
     * @return array<string, ActionDefinition>
     */
    public function actions(): array
    {
        return $this->actions;
    }

    public function actionByName(string $name): ?ActionDefinition
    {
        return $this->actions[$name] ?? null;
    }

    /**
     * @return array<string, \Closure>
     */
    public function invariants(): array
    {
        return $this->invariants;
    }

    /**
     * @return array<string, \Closure>
     */
    public function actionProperties(): array
    {
        return $this->actionProperties;
    }

    /**
     * @return array<string, \Closure>
     */
    public function constraints(): array
    {
        return $this->constraints;
    }

    public function viewProjector(): ?\Closure
    {
        return $this->viewProjector;
    }

    public function hasCustomView(): bool
    {
        return $this->viewProjector !== null;
    }

    public function allowsDeadlock(): bool
    {
        return $this->allowDeadlock;
    }

    /**
     * @return list<\Closure>
     */
    public function terminalPredicates(): array
    {
        return $this->terminalPredicates;
    }

    /**
     * @param array<string, mixed> $existing
     */
    private function assertValidUniqueName(string $name, array $existing, string $kind): void
    {
        if (trim($name) === '') {
            throw new \InvalidArgumentException(sprintf('The %s name cannot be empty.', $kind));
        }

        if (array_key_exists($name, $existing)) {
            throw new \InvalidArgumentException(sprintf('Duplicate %s name "%s".', $kind, $name));
        }
    }
}
