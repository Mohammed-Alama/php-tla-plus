<?php

declare(strict_types=1);

use TlaPlusPhp\Engine\CheckOptions;
use TlaPlusPhp\Engine\CheckStatus;
use TlaPlusPhp\Engine\Internal\BfsEngine;
use TlaPlusPhp\Exception\StateMutationException;
use TlaPlusPhp\Specification\Specification;
use TlaPlusPhp\Trace\ViolationKind;

final class MutableBox
{
    public function __construct(public int $value) {}
}

test('BfsEngine returns shortest counterexample trace on invariant violation', function () {
    $spec = Specification::define()
        ->init(['x' => 0])
        ->action('plus1', fn(array $s): array => ['x' => $s['x'] + 1])
        ->action('plus2', fn(array $s): array => ['x' => $s['x'] + 2])
        ->invariant('under-4', fn(array $s): bool => $s['x'] < 4);

    $result = (new BfsEngine())->check($spec, new CheckOptions());

    expect($result->isViolated())->toBeTrue()
        ->and($result->counterexample()?->kind)->toBe(ViolationKind::InvariantViolation)
        ->and($result->counterexample()?->violatedProperties)->toBe(['under-4'])
        ->and($result->counterexample()?->trace->stepCount())->toBe(2)
        ->and($result->counterexample()?->trace->finalState())->toBe(['x' => 4]);
});

test('BfsEngine checks initial states immediately and returns 0-step trace', function () {
    $spec = Specification::define()
        ->init(['x' => -1])
        ->action('inc', fn(array $s): array => ['x' => $s['x'] + 1])
        ->invariant('non-negative', fn(array $s): bool => $s['x'] >= 0);

    $result = (new BfsEngine())->check($spec, new CheckOptions());

    expect($result->isViolated())->toBeTrue()
        ->and($result->counterexample()?->trace->stepCount())->toBe(0)
        ->and($result->counterexample()?->trace->initialState())->toBe(['x' => -1]);
});

test('BfsEngine evaluates action properties even on cycles back to visited states', function () {
    $spec = Specification::define()
        ->init(['x' => 0])
        ->action('inc', fn(array $s): array => ['x' => $s['x'] + 1], guard: fn(array $s): bool => $s['x'] < 2)
        ->action('reset', fn(array $s): array => ['x' => 0], guard: fn(array $s): bool => $s['x'] > 0)
        ->actionProperty('monotonic', fn(array $before, array $after): bool => $after['x'] >= $before['x']);

    $result = (new BfsEngine())->check($spec, new CheckOptions());

    expect($result->isViolated())->toBeTrue()
        ->and($result->counterexample()?->kind)->toBe(ViolationKind::ActionPropertyViolation)
        ->and($result->counterexample()?->violatedProperties)->toBe(['monotonic'])
        ->and($result->counterexample()?->trace->stepCount())->toBe(2)
        ->and($result->counterexample()?->trace->steps()[1]->actionName)->toBe('reset');
});

test('BfsEngine respects constraints without falsely triggering deadlock and reports Bounded on depth/state caps', function () {
    $boundedByConstraint = Specification::define()
        ->init(['x' => 0])
        ->action('inc', fn(array $s): array => ['x' => $s['x'] + 1])
        ->action('dec', fn(array $s): array => ['x' => $s['x'] - 1], guard: fn(array $s): bool => $s['x'] > 0)
        ->constraint('cap', fn(array $s): bool => $s['x'] <= 2)
        ->invariant('non-neg', fn(array $s): bool => $s['x'] >= 0);

    $resConstraint = (new BfsEngine())->check($boundedByConstraint, new CheckOptions());
    expect($resConstraint->status())->toBe(CheckStatus::Verified)
        ->and($resConstraint->distinctStates())->toBe(3);

    $unbounded = Specification::define()
        ->init(['x' => 0])
        ->action('inc', fn(array $s): array => ['x' => $s['x'] + 1]);

    $resDepth = (new BfsEngine())->check($unbounded, new CheckOptions(maxDepth: 2));
    expect($resDepth->status())->toBe(CheckStatus::Bounded)
        ->and($resDepth->maxDepthReached())->toBe(2)
        ->and($resDepth->distinctStates())->toBe(3);

    $resStates = (new BfsEngine())->check($unbounded, new CheckOptions(maxDepth: 100, maxStates: 4));
    expect($resStates->status())->toBe(CheckStatus::Bounded)
        ->and($resStates->distinctStates())->toBe(4);
});

test('BfsEngine still checks invariants when custom view collapses distinct states', function () {
    $spec = Specification::define()
        ->init(['x' => 0, 'secret' => 'ok'])
        ->action('corrupt', fn(array $s): array => ['x' => 0, 'secret' => 'bad'])
        ->view(fn(array $s): int => $s['x'])
        ->invariant('secret-ok', fn(array $s): bool => $s['secret'] === 'ok');

    $result = (new BfsEngine())->check($spec, new CheckOptions());

    expect($result->isViolated())->toBeTrue()
        ->and($result->counterexample()?->kind)->toBe(ViolationKind::InvariantViolation)
        ->and($result->counterexample()?->trace->finalState())->toBe(['x' => 0, 'secret' => 'bad']);
});

test('BfsEngine tracks action coverage, detects deadlocks and terminal states, and handles over arrays without splatting', function () {
    $spec = Specification::define()
        ->init(['pairs' => [], 'done' => false])
        ->action(
            'addPair',
            fn(array $s, array $pair): array => ['pairs' => [...$s['pairs'], $pair], 'done' => true],
            guard: fn(array $s, array $pair): bool => ! $s['done'],
            over: fn(array $s): array => [[1, 2]],
        )
        ->action('neverEnabled', fn(array $s): array => $s, guard: fn(): bool => false)
        ->terminal(fn(array $s): bool => $s['done']);

    $result = (new BfsEngine())->check($spec, new CheckOptions());

    expect($result->status())->toBe(CheckStatus::Verified)
        ->and($result->actionCoverage())->toBe(['addPair' => 1, 'neverEnabled' => 0])
        ->and($result->unfiredActions())->toBe(['neverEnabled']);

    $deadlocking = Specification::define()
        ->init(['done' => false])
        ->action('finish', fn(): array => ['done' => true], guard: fn(array $s): bool => ! $s['done']);

    $dl = (new BfsEngine())->check($deadlocking, new CheckOptions());
    expect($dl->isViolated())->toBeTrue()
        ->and($dl->counterexample()?->kind)->toBe(ViolationKind::Deadlock);
});

test('BfsEngine throws StateMutationException on in-place mutation and wraps user exceptions into ExecutionError', function () {
    $mutating = Specification::define()
        ->init(new MutableBox(0))
        ->action('mutate', function (MutableBox $box): MutableBox {
            $box->value = 99;

            return $box;
        });

    expect(fn() => (new BfsEngine())->check($mutating, new CheckOptions()))
        ->toThrow(StateMutationException::class, 'mutate');

    $throwing = Specification::define()
        ->init(['x' => 0])
        ->action('step', fn(array $s): array => ['x' => 1], guard: fn(array $s): bool => $s['x'] === 0)
        ->action('explode', function (array $s): array {
            throw new \RuntimeException('kaboom');
        }, guard: fn(array $s): bool => $s['x'] === 1);

    $result = (new BfsEngine())->check($throwing, new CheckOptions());
    expect($result->isViolated())->toBeTrue()
        ->and($result->counterexample()?->kind)->toBe(ViolationKind::ExecutionError)
        ->and($result->counterexample()?->exception?->getMessage())->toBe('kaboom')
        ->and($result->counterexample()?->trace->stepCount())->toBe(2)
        ->and($result->counterexample()?->trace->steps()[1]->failed)->toBeTrue();
});

test('BfsEngine::findWitness locates shortest reachable target trace and handles unreachable targets', function () {
    $spec = Specification::define()
        ->init(['x' => 0])
        ->action('plus1', fn(array $s): array => ['x' => $s['x'] + 1])
        ->action('plus2', fn(array $s): array => ['x' => $s['x'] + 2])
        ->constraint('cap', fn(array $s): bool => $s['x'] <= 5);

    $found = (new BfsEngine())->findWitness($spec, fn(array $s): bool => $s['x'] === 5, new CheckOptions());
    expect($found->found())->toBeTrue()
        ->and($found->status())->toBe(CheckStatus::Verified)
        ->and($found->trace()?->stepCount())->toBe(3)
        ->and($found->trace()?->finalState())->toBe(['x' => 5]);

    $missing = (new BfsEngine())->findWitness($spec, fn(array $s): bool => $s['x'] === 99, new CheckOptions());
    expect($missing->found())->toBeFalse()
        ->and($missing->status())->toBe(CheckStatus::Verified)
        ->and($missing->trace())->toBeNull();

    $boundedMissing = (new BfsEngine())->findWitness($spec, fn(array $s): bool => $s['x'] === 5, new CheckOptions(maxDepth: 1));
    expect($boundedMissing->found())->toBeFalse()
        ->and($boundedMissing->status())->toBe(CheckStatus::Bounded)
        ->and($boundedMissing->trace())->toBeNull();
});
