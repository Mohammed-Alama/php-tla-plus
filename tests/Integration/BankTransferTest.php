<?php

declare(strict_types=1);

use TlaPlusPhp\Engine\CheckStatus;
use TlaPlusPhp\Engine\ModelChecker;
use TlaPlusPhp\Specification\Specification;

test('bank transfer spec exposes double-spend race and verifies atomic fix with balance conservation', function () {
    $workers = ['W1', 'W2'];

    $buggy = Specification::define()
        ->init([
            'alice' => 100,
            'bob' => 0,
            'workers' => ['W1' => 'idle', 'W2' => 'idle'],
        ])
        ->action(
            'checkBalance',
            fn(array $s, string $w): array => array_merge($s, ['workers' => array_merge($s['workers'], [$w => 'approved'])]),
            guard: fn(array $s, string $w): bool => $s['workers'][$w] === 'idle' && $s['alice'] >= 80,
            over: $workers,
        )
        ->action(
            'debit',
            fn(array $s, string $w): array => [
                'alice' => $s['alice'] - 80,
                'bob' => $s['bob'] + 80,
                'workers' => array_merge($s['workers'], [$w => 'done']),
            ],
            guard: fn(array $s, string $w): bool => $s['workers'][$w] === 'approved',
            over: $workers,
        )
        ->allowDeadlock()
        ->invariant('no-overdraft', fn(array $s): bool => $s['alice'] >= 0)
        ->actionProperty(
            'total-conserved',
            fn(array $b, array $a): bool => ($b['alice'] + $b['bob']) === ($a['alice'] + $a['bob']),
        );

    $bugResult = ModelChecker::bfs($buggy)->check();
    $counterexample = $bugResult->counterexample();
    expect($bugResult->isViolated())->toBeTrue()
        ->and($counterexample)->not->toBeNull()
        ->and($counterexample?->violatedProperties)->toBe(['no-overdraft']);

    if ($counterexample !== null) {
        $replay = ModelChecker::bfs($buggy)->replay($counterexample->trace);
        expect($replay->isViolated())->toBeTrue()
            ->and($replay->counterexample()?->violatedProperties)->toBe(['no-overdraft']);
    }

    $simBug = ModelChecker::simulate($buggy, seed: 77, runs: 50, maxDepth: 10)->check();
    expect($simBug->isViolated())->toBeTrue()
        ->and($simBug->seed())->toBe(77);

    $fixed = Specification::define()
        ->init([
            'alice' => 100,
            'bob' => 0,
            'workers' => ['W1' => 'idle', 'W2' => 'idle'],
        ])
        ->action(
            'transfer',
            fn(array $s, string $w): array => [
                'alice' => $s['alice'] - 80,
                'bob' => $s['bob'] + 80,
                'workers' => array_merge($s['workers'], [$w => 'done']),
            ],
            guard: fn(array $s, string $w): bool => $s['workers'][$w] === 'idle' && $s['alice'] >= 80,
            over: $workers,
        )
        ->terminal(fn(array $s): bool => $s['alice'] < 80 || ($s['workers']['W1'] === 'done' && $s['workers']['W2'] === 'done'))
        ->invariant('no-overdraft', fn(array $s): bool => $s['alice'] >= 0)
        ->actionProperty(
            'total-conserved',
            fn(array $b, array $a): bool => ($b['alice'] + $b['bob']) === ($a['alice'] + $a['bob']),
        );

    $fixedResult = ModelChecker::bfs($fixed)->verify(exhaustive: true);
    expect($fixedResult->status())->toBe(CheckStatus::Verified)
        ->and($fixedResult->distinctStates())->toBe(3);
});
