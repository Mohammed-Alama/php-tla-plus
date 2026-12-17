<?php

declare(strict_types=1);

use TlaPlusPhp\Engine\CheckStatus;
use TlaPlusPhp\Engine\ModelChecker;
use TlaPlusPhp\Exception\DeadlockException;
use TlaPlusPhp\Specification\Specification;

test('order workflow passes deadlock verification with terminal end states and fails when stuck non-terminal', function () {
    $base = Specification::define()
        ->init(['status' => 'pending'])
        ->action('pay', fn(): array => ['status' => 'paid'], guard: fn(array $s): bool => $s['status'] === 'pending')
        ->action('ship', fn(): array => ['status' => 'shipped'], guard: fn(array $s): bool => $s['status'] === 'paid')
        ->action('deliver', fn(): array => ['status' => 'delivered'], guard: fn(array $s): bool => $s['status'] === 'shipped')
        ->action('cancel', fn(): array => ['status' => 'cancelled'], guard: fn(array $s): bool => in_array($s['status'], ['pending', 'paid'], true))
        ->terminal(fn(array $s): bool => $s['status'] === 'delivered')
        ->terminal(fn(array $s): bool => $s['status'] === 'cancelled');

    $valid = $base->invariant(
        'valid-status',
        fn(array $s): bool => in_array($s['status'], ['pending', 'paid', 'shipped', 'delivered', 'cancelled'], true),
    );

    expect($valid)->toVerify(exhaustive: true)
        ->and(ModelChecker::bfs($valid)->verify(exhaustive: true)->status())->toBe(CheckStatus::Verified);

    $stuck = $base
        ->action('hold', fn(): array => ['status' => 'on_hold'], guard: fn(array $s): bool => $s['status'] === 'paid')
        ->invariant(
            'valid-status-with-hold',
            fn(array $s): bool => in_array($s['status'], ['pending', 'paid', 'shipped', 'delivered', 'cancelled', 'on_hold'], true),
        );

    expect($stuck)->toDeadlock()
        ->and(fn() => ModelChecker::bfs($stuck)->verify())->toThrow(DeadlockException::class);
});
