<?php

declare(strict_types=1);

namespace TlaPlusPhp\Pest;

use PHPUnit\Framework\Assert;
use PHPUnit\Framework\ExpectationFailedException;
use TlaPlusPhp\Engine\CheckOptions;
use TlaPlusPhp\Engine\CheckStatus;
use TlaPlusPhp\Engine\ModelChecker;
use TlaPlusPhp\Engine\SearchStrategy;
use TlaPlusPhp\Specification\Specification;
use TlaPlusPhp\Trace\TracePrinter;
use TlaPlusPhp\Trace\ViolationKind;

/**
 * Registers custom Pest expectations for Specification verification when Pest is installed.
 */
final class PestIntegration
{
    private static bool $registered = false;

    public static function register(): void
    {
        if (self::$registered || ! class_exists(\Pest\Expectation::class)) {
            return;
        }

        self::$registered = true;
        (new self())->installExpectations();
    }

    public static function assertToVerify(
        mixed $value,
        ?int $maxDepth = null,
        ?int $maxStates = null,
        bool $exhaustive = false,
        ?SearchStrategy $strategy = null,
        ?int $seed = null,
    ): void {
        $spec = self::requireSpecification($value);
        $checker = self::buildChecker($spec, $strategy ?? SearchStrategy::Bfs, $maxDepth, $maxStates, $seed);
        $result = $checker->check();

        if ($result->isViolated()) {
            $counterexample = $result->counterexample();
            $message = $counterexample !== null
                ? (new TracePrinter())->printCounterexample($counterexample)
                : 'Specification verification failed.';

            self::fail('Failed asserting that specification verifies.' . $message);
        }

        if ($exhaustive && $result->status() === CheckStatus::Bounded) {
            self::fail(sprintf(
                'Failed asserting exhaustive verification: search stopped in Bounded state (%d distinct states, max depth %d).',
                $result->distinctStates(),
                $result->maxDepthReached(),
            ));
        }

        self::pass();
    }

    public static function assertToReach(
        mixed $value,
        \Closure $predicate,
        ?int $maxDepth = null,
        ?int $maxStates = null,
    ): void {
        $spec = self::requireSpecification($value);
        $checker = self::buildChecker($spec, SearchStrategy::Bfs, $maxDepth, $maxStates, null);
        $witness = $checker->findWitness($predicate);

        if (! $witness->found()) {
            self::fail(sprintf(
                'Failed asserting that a target state is reachable (status: %s, distinct states: %d, max depth: %d).',
                $witness->status()->value,
                $witness->distinctStates(),
                $witness->maxDepthReached(),
            ));
        }

        self::pass();
    }

    public static function assertToViolateInvariant(
        mixed $value,
        string $name,
        ?int $maxDepth = null,
        ?int $maxStates = null,
    ): void {
        self::assertExpectedViolation(
            $value,
            ViolationKind::InvariantViolation,
            $name,
            sprintf('violates invariant "%s"', $name),
            $maxDepth,
            $maxStates,
        );
    }

    public static function assertToViolateActionProperty(
        mixed $value,
        string $name,
        ?int $maxDepth = null,
        ?int $maxStates = null,
    ): void {
        self::assertExpectedViolation(
            $value,
            ViolationKind::ActionPropertyViolation,
            $name,
            sprintf('violates action property "%s"', $name),
            $maxDepth,
            $maxStates,
        );
    }

    public static function assertToDeadlock(
        mixed $value,
        ?int $maxDepth = null,
        ?int $maxStates = null,
    ): void {
        self::assertExpectedViolation(
            $value,
            ViolationKind::Deadlock,
            null,
            'deadlocks',
            $maxDepth,
            $maxStates,
        );
    }

    private function installExpectations(): void
    {
        /** @var \Pest\Expectation<mixed> $expectation */
        $expectation = new \Pest\Expectation(null);

        $this->registerExpectation(
            $expectation,
            'toVerify',
            /** @return \Pest\Expectation<mixed> */
            function (
                ?int $maxDepth = null,
                ?int $maxStates = null,
                bool $exhaustive = false,
                ?SearchStrategy $strategy = null,
                ?int $seed = null,
            ): \Pest\Expectation {
                PestIntegration::assertToVerify($this->value, $maxDepth, $maxStates, $exhaustive, $strategy, $seed);

                return $this;
            },
        );

        $this->registerExpectation(
            $expectation,
            'toReach',
            /** @return \Pest\Expectation<mixed> */
            function (\Closure $predicate, ?int $maxDepth = null, ?int $maxStates = null): \Pest\Expectation {
                PestIntegration::assertToReach($this->value, $predicate, $maxDepth, $maxStates);

                return $this;
            },
        );

        $this->registerExpectation(
            $expectation,
            'toViolateInvariant',
            /** @return \Pest\Expectation<mixed> */
            function (string $name, ?int $maxDepth = null, ?int $maxStates = null): \Pest\Expectation {
                PestIntegration::assertToViolateInvariant($this->value, $name, $maxDepth, $maxStates);

                return $this;
            },
        );

        $this->registerExpectation(
            $expectation,
            'toViolateActionProperty',
            /** @return \Pest\Expectation<mixed> */
            function (string $name, ?int $maxDepth = null, ?int $maxStates = null): \Pest\Expectation {
                PestIntegration::assertToViolateActionProperty($this->value, $name, $maxDepth, $maxStates);

                return $this;
            },
        );

        $this->registerExpectation(
            $expectation,
            'toDeadlock',
            /** @return \Pest\Expectation<mixed> */
            function (?int $maxDepth = null, ?int $maxStates = null): \Pest\Expectation {
                PestIntegration::assertToDeadlock($this->value, $maxDepth, $maxStates);

                return $this;
            },
        );
    }

    /**
     * @param \Pest\Expectation<mixed> $expectation
     * @param-closure-this \Pest\Expectation<mixed> $callback
     */
    private function registerExpectation(\Pest\Expectation $expectation, string $name, \Closure $callback): void
    {
        $expectation->extend($name, $callback);
    }

    private static function assertExpectedViolation(
        mixed $value,
        ViolationKind $expectedKind,
        ?string $propertyName,
        string $expectedDescription,
        ?int $maxDepth,
        ?int $maxStates,
    ): void {
        $spec = self::requireSpecification($value);
        $result = self::buildChecker($spec, SearchStrategy::Bfs, $maxDepth, $maxStates, null)->check();
        $ce = $result->counterexample();

        $matchesKind = $result->isViolated() && $ce !== null && $ce->kind === $expectedKind;
        $matchesProperty = $propertyName === null || ($ce !== null && in_array($propertyName, $ce->violatedProperties, true));

        if (! $matchesKind || ! $matchesProperty) {
            $actual = $ce !== null ? $ce->summary() : sprintf('status "%s"', $result->status()->value);
            self::fail(sprintf('Failed asserting that specification %s (got %s).', $expectedDescription, $actual));
        }

        self::pass();
    }

    private static function requireSpecification(mixed $value): Specification
    {
        if (! $value instanceof Specification) {
            self::fail(sprintf('Expected an instance of %s, got %s.', Specification::class, get_debug_type($value)));
        }

        return $value;
    }

    private static function pass(): void
    {
        Assert::assertThat(null, Assert::anything());
    }

    private static function fail(string $message): never
    {
        self::pass();

        throw new ExpectationFailedException($message);
    }

    private static function buildChecker(
        Specification $spec,
        SearchStrategy $strategy,
        ?int $maxDepth,
        ?int $maxStates,
        ?int $seed,
    ): ModelChecker {
        $defaults = new CheckOptions();
        $options = new CheckOptions(
            maxDepth: $maxDepth ?? $defaults->maxDepth,
            maxStates: $maxStates ?? $defaults->maxStates,
            seed: $seed,
        );

        return match ($strategy) {
            SearchStrategy::Bfs => ModelChecker::bfs($spec, $options),
            SearchStrategy::Dfs => ModelChecker::dfs($spec, $options),
            SearchStrategy::Simulation => ModelChecker::simulate($spec, $options->seed, $options->runs, $options->maxDepth)
                ->maxStates($options->maxStates),
        };
    }
}
