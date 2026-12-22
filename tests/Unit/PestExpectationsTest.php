<?php

declare(strict_types=1);

use PHPUnit\Framework\Assert;
use PHPUnit\Framework\ExpectationFailedException;
use TlaPlusPhp\Engine\SearchStrategy;
use TlaPlusPhp\Specification\Specification;

test('toVerify passes on valid specs and fails with counterexample trace on violations or non-exhaustive bounded runs', function () {
    $safe = Specification::define()
        ->init(['x' => 0])
        ->action('inc', fn(array $s): array => ['x' => $s['x'] + 1], guard: fn(array $s): bool => $s['x'] < 3)
        ->action('dec', fn(array $s): array => ['x' => $s['x'] - 1], guard: fn(array $s): bool => $s['x'] > 0)
        ->invariant('bounds', fn(array $s): bool => $s['x'] >= 0 && $s['x'] <= 3);

    expect($safe)->toVerify(exhaustive: true)
        ->and($safe)->toVerify(maxDepth: 5, strategy: SearchStrategy::Dfs)
        ->and($safe)->toVerify(maxDepth: 5, strategy: SearchStrategy::Simulation, seed: 42);

    $buggy = Specification::define()
        ->init(['x' => 0])
        ->action('inc', fn(array $s): array => ['x' => $s['x'] + 1])
        ->invariant('lt2', fn(array $s): bool => $s['x'] < 2);

    expect(fn() => expect($buggy)->toVerify())
        ->toThrow(ExpectationFailedException::class, 'TLA+ COUNTEREXAMPLE');

    $unbounded = Specification::define()
        ->init(['x' => 0])
        ->action('inc', fn(array $s): array => ['x' => $s['x'] + 1]);

    expect($unbounded)->toVerify(maxDepth: 2)
        ->and(fn() => expect($unbounded)->toVerify(maxDepth: 2, exhaustive: true))
        ->toThrow(ExpectationFailedException::class, 'Bounded');
});

test('toReach asserts target reachability and fails when unreachable', function () {
    $spec = Specification::define()
        ->init(['x' => 0])
        ->action('inc', fn(array $s): array => ['x' => $s['x'] + 1])
        ->constraint('cap', fn(array $s): bool => $s['x'] <= 3);

    expect($spec)->toReach(fn(array $s): bool => $s['x'] === 3)
        ->and(fn() => expect($spec)->toReach(fn(array $s): bool => $s['x'] === 99))
        ->toThrow(ExpectationFailedException::class, 'reachable');
});

test('toViolateInvariant, toViolateActionProperty, and toDeadlock assert expected failures', function () {
    $invBug = Specification::define()
        ->init(['x' => 0])
        ->action('inc', fn(array $s): array => ['x' => $s['x'] + 1])
        ->invariant('lt2', fn(array $s): bool => $s['x'] < 2);

    $propBug = Specification::define()
        ->init(['x' => 0])
        ->action('drop', fn(): array => ['x' => -1])
        ->actionProperty('monotonic', fn(array $b, array $a): bool => $a['x'] >= $b['x']);

    $deadlockBug = Specification::define()
        ->init(['x' => 0])
        ->action('once', fn(): array => ['x' => 1], guard: fn(array $s): bool => $s['x'] === 0);

    $safe = Specification::define()
        ->init(['x' => 0])
        ->action('stay', fn(array $s): array => $s)
        ->invariant('ok', fn(): bool => true);

    expect($invBug)->toViolateInvariant('lt2')
        ->and($propBug)->toViolateActionProperty('monotonic')
        ->and($deadlockBug)->toDeadlock()
        ->and(fn() => expect($safe)->toViolateInvariant('ok'))->toThrow(ExpectationFailedException::class)
        ->and(fn() => expect($safe)->toViolateActionProperty('ok'))->toThrow(ExpectationFailedException::class)
        ->and(fn() => expect($safe)->toDeadlock())->toThrow(ExpectationFailedException::class)
        ->and(fn() => expect('not-a-spec')->toVerify())->toThrow(ExpectationFailedException::class);
});

test('src/Pest/Autoload.php registers all expectations even when loaded before Pest Functions.php', function () {
    $root = dirname(__DIR__, 2);
    $script = sprintf(
        <<<'PHP'
        require %s;
        $loader = new \Composer\Autoload\ClassLoader();
        foreach (require %s as $prefix => $paths) {
            $loader->addPsr4($prefix, $paths);
        }
        $loader->register();
        if (function_exists('expect')) {
            fwrite(STDERR, "expect() should not exist in isolated PSR-4 load test\n");
            exit(2);
        }
        require %s;
        $names = ['toVerify', 'toReach', 'toViolateInvariant', 'toViolateActionProperty', 'toDeadlock'];
        $status = [];
        foreach ($names as $name) {
            $status[$name] = \Pest\Expectation::hasExtend($name);
        }
        echo json_encode($status, JSON_THROW_ON_ERROR);
        PHP,
        var_export($root . '/vendor/composer/ClassLoader.php', true),
        var_export($root . '/vendor/composer/autoload_psr4.php', true),
        var_export($root . '/src/Pest/Autoload.php', true),
    );

    $cmd = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($script);
    $output = [];
    $exitCode = 0;
    exec($cmd, $output, $exitCode);

    expect($exitCode)->toBe(0)
        ->and(json_decode(implode("\n", $output), true, 512, JSON_THROW_ON_ERROR))->toBe([
            'toVerify' => true,
            'toReach' => true,
            'toViolateInvariant' => true,
            'toViolateActionProperty' => true,
            'toDeadlock' => true,
        ]);
});

test('custom Pest expectations increment PHPUnit assertion count so failOnRisky passes', function () {
    $safe = Specification::define()
        ->init(['x' => 0])
        ->action('inc', fn(array $s): array => ['x' => $s['x'] + 1], guard: fn(array $s): bool => $s['x'] < 1)
        ->action('dec', fn(array $s): array => ['x' => $s['x'] - 1], guard: fn(array $s): bool => $s['x'] > 0)
        ->invariant('bounds', fn(array $s): bool => $s['x'] >= 0 && $s['x'] <= 1);

    $invBug = Specification::define()
        ->init(['x' => 0])
        ->action('inc', fn(array $s): array => ['x' => $s['x'] + 1])
        ->invariant('lt2', fn(array $s): bool => $s['x'] < 2);

    $propBug = Specification::define()
        ->init(['x' => 0])
        ->action('drop', fn(): array => ['x' => -1])
        ->actionProperty('monotonic', fn(array $b, array $a): bool => $a['x'] >= $b['x']);

    $deadlockBug = Specification::define()
        ->init(['x' => 0])
        ->action('once', fn(): array => ['x' => 1], guard: fn(array $s): bool => $s['x'] === 0);

    $before = Assert::getCount();
    expect($safe)->toVerify(exhaustive: true);
    $afterVerify = Assert::getCount();
    expect($safe)->toReach(fn(array $s): bool => $s['x'] === 1);
    $afterReach = Assert::getCount();
    expect($invBug)->toViolateInvariant('lt2');
    $afterInv = Assert::getCount();
    expect($propBug)->toViolateActionProperty('monotonic');
    $afterProp = Assert::getCount();
    expect($deadlockBug)->toDeadlock();
    $afterDeadlock = Assert::getCount();
    expect($invBug)->not->toVerify();
    $afterNotVerify = Assert::getCount();

    expect($afterVerify)->toBe($before + 1)
        ->and($afterReach)->toBe($afterVerify + 1)
        ->and($afterInv)->toBe($afterReach + 1)
        ->and($afterProp)->toBe($afterInv + 1)
        ->and($afterDeadlock)->toBe($afterProp + 1)
        ->and($afterNotVerify)->toBe($afterDeadlock + 1);
});
