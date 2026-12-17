<?php

declare(strict_types=1);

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
