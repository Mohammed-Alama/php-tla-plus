<?php

declare(strict_types=1);

use TlaPlusPhp\Engine\CheckStatus;
use TlaPlusPhp\Engine\ModelChecker;
use TlaPlusPhp\Exception\ActionPropertyViolationException;
use TlaPlusPhp\Exception\DeadlockException;
use TlaPlusPhp\Exception\InvariantViolationException;
use TlaPlusPhp\Exception\VerificationFailedException;
use TlaPlusPhp\Specification\Specification;
use TlaPlusPhp\Trace\Step;
use TlaPlusPhp\Trace\Trace;
use TlaPlusPhp\Trace\ViolationKind;

test('ModelChecker::dfs verifies specs and catches violations', function () {
    $safe = Specification::define()
        ->init(['x' => 0])
        ->action('inc', fn(array $s): array => ['x' => $s['x'] + 1], guard: fn(array $s): bool => $s['x'] < 3)
        ->action('reset', fn(): array => ['x' => 0], guard: fn(array $s): bool => true)
        ->invariant('in-range', fn(array $s): bool => $s['x'] >= 0 && $s['x'] <= 3);

    $result = ModelChecker::dfs($safe)->check();

    expect($result->status())->toBe(CheckStatus::Verified)
        ->and($result->distinctStates())->toBe(4);

    $buggy = Specification::define()
        ->init(['x' => 0])
        ->action('inc', fn(array $s): array => ['x' => $s['x'] + 1])
        ->invariant('under-3', fn(array $s): bool => $s['x'] < 3);

    $violated = ModelChecker::dfs($buggy)->check();
    expect($violated->isViolated())->toBeTrue()
        ->and($violated->counterexample()?->kind)->toBe(ViolationKind::InvariantViolation)
        ->and($violated->counterexample()?->violatedProperties)->toBe(['under-3']);

    $unbounded = Specification::define()
        ->init(['x' => 0])
        ->action('inc', fn(array $s): array => ['x' => $s['x'] + 1]);

    $depthBounded = ModelChecker::dfs($unbounded)->maxDepth(2)->check();
    expect($depthBounded->status())->toBe(CheckStatus::Bounded)
        ->and($depthBounded->maxDepthReached())->toBe(2);

    $stateBounded = ModelChecker::dfs($unbounded)->maxDepth(100)->maxStates(3)->check();
    expect($stateBounded->status())->toBe(CheckStatus::Bounded)
        ->and($stateBounded->distinctStates())->toBe(3);
});

test('ModelChecker::simulate runs deterministic seeded walks and always returns Bounded when passing', function () {
    $safe = Specification::define()
        ->init(['x' => 0])
        ->action('inc', fn(array $s): array => ['x' => $s['x'] + 1], guard: fn(array $s): bool => $s['x'] < 10)
        ->action('dec', fn(array $s): array => ['x' => $s['x'] - 1], guard: fn(array $s): bool => $s['x'] > 0)
        ->invariant('bounds', fn(array $s): bool => $s['x'] >= 0 && $s['x'] <= 10);

    $auto = ModelChecker::simulate($safe, runs: 5, maxDepth: 10)->check();
    expect($auto->status())->toBe(CheckStatus::Bounded)
        ->and($auto->seed())->not->toBeNull();

    $buggy = Specification::define()
        ->init(['x' => 0])
        ->action('inc', fn(array $s): array => ['x' => $s['x'] + 1])
        ->action('dec', fn(array $s): array => ['x' => $s['x'] - 1])
        ->invariant('no-negative-two', fn(array $s): bool => $s['x'] > -2);

    $r1 = ModelChecker::simulate($buggy, seed: 12345, runs: 20, maxDepth: 20)->check();
    $r2 = ModelChecker::simulate($buggy, seed: 12345, runs: 20, maxDepth: 20)->check();

    expect($r1->isViolated())->toBeTrue()
        ->and($r1->seed())->toBe(12345)
        ->and($r1->counterexample()?->seed)->toBe(12345)
        ->and($r1->counterexample()?->trace->steps())->toEqual($r2->counterexample()?->trace->steps());
});

test('ModelChecker::verify throws typed exceptions and enforces exhaustive flag on Bounded results', function () {
    $invBug = Specification::define()
        ->init(['x' => 0])
        ->action('inc', fn(array $s): array => ['x' => $s['x'] + 1])
        ->invariant('lt2', fn(array $s): bool => $s['x'] < 2);

    expect(fn() => ModelChecker::bfs($invBug)->verify())->toThrow(InvariantViolationException::class, 'lt2');

    $propBug = Specification::define()
        ->init(['x' => 0])
        ->action('drop', fn(): array => ['x' => -1])
        ->actionProperty('non-decreasing', fn(array $b, array $a): bool => $a['x'] >= $b['x']);

    expect(fn() => ModelChecker::bfs($propBug)->verify())->toThrow(ActionPropertyViolationException::class, 'non-decreasing');

    $deadlockBug = Specification::define()
        ->init(['x' => 0])
        ->action('once', fn(): array => ['x' => 1], guard: fn(array $s): bool => $s['x'] === 0);

    expect(fn() => ModelChecker::bfs($deadlockBug)->verify())->toThrow(DeadlockException::class, 'Deadlock');

    $unboundedSafe = Specification::define()
        ->init(['x' => 0])
        ->action('inc', fn(array $s): array => ['x' => $s['x'] + 1]);

    expect(ModelChecker::bfs($unboundedSafe)->maxDepth(3)->verify()->status())->toBe(CheckStatus::Bounded)
        ->and(fn() => ModelChecker::bfs($unboundedSafe)->maxDepth(3)->verify(exhaustive: true))
        ->toThrow(VerificationFailedException::class, 'Exhaustive verification requested');
});

test('ModelChecker::replay validates traces and step arrays against specification rules', function () {
    $spec = Specification::define()
        ->init(['x' => 0])
        ->action('add', fn(array $s, int $n): array => ['x' => $s['x'] + $n], guard: fn(array $s, int $n): bool => $s['x'] + $n <= 5, over: [1, 2])
        ->invariant('le5', fn(array $s): bool => $s['x'] <= 5);

    $trace = new Trace(['x' => 0], [
        new Step('add', [2], ['x' => 0], ['x' => 2]),
        new Step('add', [2], ['x' => 2], ['x' => 4]),
    ]);

    $ok = ModelChecker::bfs($spec)->replay($trace);
    expect($ok->status())->toBe(CheckStatus::Verified)
        ->and($ok->transitionsEvaluated())->toBe(2)
        ->and($ok->actionCoverage())->toBe(['add' => 2]);

    $badDomain = ModelChecker::bfs($spec)->replay([['action' => 'add', 'args' => [99]]]);
    expect($badDomain->isViolated())->toBeTrue()
        ->and($badDomain->counterexample()?->kind)->toBe(ViolationKind::ExecutionError);

    $disabledGuard = ModelChecker::bfs($spec)->replay([['add', [2]], ['add', [2]], ['add', [2]]]);
    expect($disabledGuard->isViolated())->toBeTrue()
        ->and($disabledGuard->counterexample()?->kind)->toBe(ViolationKind::ExecutionError);

    $propSpec = Specification::define()
        ->init(['x' => 2])
        ->action('dec', fn(array $s): array => ['x' => $s['x'] - 1])
        ->actionProperty('non-decreasing', fn(array $b, array $a): bool => $a['x'] >= $b['x']);

    $propViolation = ModelChecker::bfs($propSpec)->replay([['action' => 'dec', 'args' => []]]);
    expect($propViolation->isViolated())->toBeTrue()
        ->and($propViolation->counterexample()?->kind)->toBe(ViolationKind::ActionPropertyViolation)
        ->and($propViolation->counterexample()?->violatedProperties)->toBe(['non-decreasing']);
});

test('ModelChecker rejects specifications without initial states', function () {
    $empty = Specification::define()->action('noop', fn(array $s): array => $s);

    expect(fn() => ModelChecker::bfs($empty)->check())->toThrow(\InvalidArgumentException::class, 'initial state');
});
