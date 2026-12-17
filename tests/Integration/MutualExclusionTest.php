<?php

declare(strict_types=1);

use TlaPlusPhp\Engine\CheckStatus;
use TlaPlusPhp\Engine\ModelChecker;
use TlaPlusPhp\Specification\Specification;
use TlaPlusPhp\Support\Sets;

test('two-process mutual exclusion holds with proper guard and fails without it', function () {
    $processes = ['P1', 'P2'];

    $safe = Specification::define()
        ->init(['P1' => 'idle', 'P2' => 'idle'])
        ->action(
            'request',
            fn(array $s, string $p): array => array_merge($s, [$p => 'waiting']),
            guard: fn(array $s, string $p): bool => $s[$p] === 'idle',
            over: $processes,
        )
        ->action(
            'enter',
            fn(array $s, string $p): array => array_merge($s, [$p => 'critical']),
            guard: fn(array $s, string $p): bool => $s[$p] === 'waiting'
                && Sets::forall(
                    $processes,
                    fn(string $q): bool => $q === $p || $s[$q] !== 'critical',
                ),
            over: $processes,
        )
        ->action(
            'release',
            fn(array $s, string $p): array => array_merge($s, [$p => 'idle']),
            guard: fn(array $s, string $p): bool => $s[$p] === 'critical',
            over: $processes,
        )
        ->invariant(
            'mutex',
            fn(array $s): bool => ! ($s['P1'] === 'critical' && $s['P2'] === 'critical'),
        );

    $result = ModelChecker::bfs($safe)->verify(exhaustive: true);
    expect($result->status())->toBe(CheckStatus::Verified)
        ->and($result->distinctStates())->toBe(8)
        ->and($result->unfiredActions())->toBe([]);

    $unsafe = Specification::define()
        ->init(['P1' => 'idle', 'P2' => 'idle'])
        ->action('request', fn(array $s, string $p): array => array_merge($s, [$p => 'waiting']), guard: fn(array $s, string $p): bool => $s[$p] === 'idle', over: $processes)
        ->action('enter', fn(array $s, string $p): array => array_merge($s, [$p => 'critical']), guard: fn(array $s, string $p): bool => $s[$p] === 'waiting', over: $processes)
        ->action('release', fn(array $s, string $p): array => array_merge($s, [$p => 'idle']), guard: fn(array $s, string $p): bool => $s[$p] === 'critical', over: $processes)
        ->invariant('mutex', fn(array $s): bool => ! ($s['P1'] === 'critical' && $s['P2'] === 'critical'));

    expect($unsafe)->toViolateInvariant('mutex');

    $ce = ModelChecker::bfs($unsafe)->check()->counterexample();
    expect($ce?->trace->stepCount())->toBe(4)
        ->and($ce?->trace->finalState())->toBe(['P1' => 'critical', 'P2' => 'critical']);
});
