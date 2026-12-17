<?php

declare(strict_types=1);

use TlaPlusPhp\Engine\CheckStatus;
use TlaPlusPhp\Engine\ModelChecker;
use TlaPlusPhp\Specification\Specification;

test('bounded counter verifies safe spec and catches unsafe decrement', function () {
    $safe = Specification::define()
        ->init(['counter' => 0])
        ->action('inc', fn(array $s): array => ['counter' => $s['counter'] + 1], guard: fn(array $s): bool => $s['counter'] < 3)
        ->action('dec', fn(array $s): array => ['counter' => $s['counter'] - 1], guard: fn(array $s): bool => $s['counter'] > 0)
        ->invariant('non-negative', fn(array $s): bool => $s['counter'] >= 0)
        ->invariant('at-most-3', fn(array $s): bool => $s['counter'] <= 3);

    $result = ModelChecker::bfs($safe)->verify(exhaustive: true);
    expect($result->status())->toBe(CheckStatus::Verified)
        ->and($result->distinctStates())->toBe(4)
        ->and($result->unfiredActions())->toBe([]);

    $unsafe = Specification::define()
        ->init(['counter' => 1])
        ->action('inc', fn(array $s): array => ['counter' => $s['counter'] + 1], guard: fn(array $s): bool => $s['counter'] < 3)
        ->action('dec', fn(array $s): array => ['counter' => $s['counter'] - 1])
        ->invariant('non-negative', fn(array $s): bool => $s['counter'] >= 0);

    expect($unsafe)->toViolateInvariant('non-negative');

    $ce = ModelChecker::bfs($unsafe)->check()->counterexample();
    expect($ce?->trace->stepCount())->toBe(2)
        ->and($ce?->trace->finalState())->toBe(['counter' => -1]);
});
