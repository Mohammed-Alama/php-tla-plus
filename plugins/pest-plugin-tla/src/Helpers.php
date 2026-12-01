<?php

declare(strict_types=1);

namespace TlaPlusPhp\PestPlugin;

use TlaPlusPhp\Engine\ModelChecker;
use TlaPlusPhp\Engine\SeededRandomizer;
use TlaPlusPhp\Engine\StateSpaceExplorer;
use TlaPlusPhp\Support\StateHasher;

/**
 * Registers the global TLA+ Pest DSL helpers against the active Pest evaluation
 * instance without breaking the underlying PHPUnit assertion lifecycle.
 */
final class Helpers
{
    private static ?ModelChecker $modelChecker = null;

    public static function modelCheck(
        mixed $initialState,
        \Closure $configure,
        \Closure $run,
    ): void {
        $checker = self::ensureModelChecker();

        $configure($checker);

        $explorer = new StateSpaceExplorer(
            $checker,
            new SeededRandomizer(random_int(0, PHP_INT_MAX)),
            maxDepth: 100,
        );

        $trace = $explorer->explore(
            $initialState,
            onStep: $run,
        );

        // If we reach here, no invariant was violated — success.
    }

    public static function invariant(string $name, \Closure $predicate): void
    {
        self::ensureModelChecker()->registerInvariant($name, $predicate);
    }

    public static function action(string $name, callable $transition): void
    {
        self::ensureModelChecker()->registerAction($name, $transition);
    }

    public static function withSeed(int $seed): SeededRandomizer
    {
        return new SeededRandomizer($seed);
    }

    public static function hasher(): StateHasher
    {
        return new StateHasher();
    }

    private static function ensureModelChecker(): ModelChecker
    {
        if (self::$modelChecker === null) {
            self::$modelChecker = new ModelChecker(new StateHasher());
        }

        return self::$modelChecker;
    }

    public static function reset(): void
    {
        self::$modelChecker = null;
    }
}

/**
 * Global DSL helper: define and run a model check.
 *
 * @param mixed $initialState
 */
function modelCheck(mixed $initialState, \Closure $configure, \Closure $run): void
{
    \TlaPlusPhp\PestPlugin\Helpers::modelCheck($initialState, $configure, $run);
}

/**
 * Register an invariant predicate against the current model checker.
 */
function invariant(string $name, \Closure $predicate): void
{
    \TlaPlusPhp\PestPlugin\Helpers::invariant($name, $predicate);
}

/**
 * Register a state-transition action against the current model checker.
 */
function action(string $name, callable $transition): void
{
    \TlaPlusPhp\PestPlugin\Helpers::action($name, $transition);
}
