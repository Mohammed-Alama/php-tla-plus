<?php

declare(strict_types=1);

use TlaPlusPhp\Specification\Specification;

test('Specification builder is immutable and derives copies safely', function () {
    $projector = fn(array $s): int => $s['counter'];

    $base = Specification::define()
        ->init(['counter' => 0])
        ->action('inc', fn(array $s): array => ['counter' => $s['counter'] + 1])
        ->invariant('non-negative', fn(array $s): bool => $s['counter'] >= 0);

    $extended = $base
        ->init(['counter' => 1])
        ->action('dec', fn(array $s): array => ['counter' => $s['counter'] - 1], guard: fn(array $s): bool => $s['counter'] > 0)
        ->actionProperty('step-delta', fn(array $before, array $after): bool => abs($after['counter'] - $before['counter']) === 1)
        ->constraint('cap', fn(array $s): bool => $s['counter'] <= 5)
        ->view($projector)
        ->allowDeadlock()
        ->terminal(fn(array $s): bool => $s['counter'] === 5);

    $revertedDeadlock = $extended->allowDeadlock(false);

    expect($base->initialStates())->toHaveCount(1)
        ->and($base->actions())->toHaveCount(1)
        ->and($base->invariants())->toHaveCount(1)
        ->and($base->actionProperties())->toBeEmpty()
        ->and($base->constraints())->toBeEmpty()
        ->and($base->hasCustomView())->toBeFalse()
        ->and($base->viewProjector())->toBeNull()
        ->and($base->allowsDeadlock())->toBeFalse()
        ->and($base->terminalPredicates())->toBeEmpty()
        ->and($extended->initialStates())->toHaveCount(2)
        ->and($extended->actions())->toHaveCount(2)
        ->and($extended->actionByName('dec')?->guard)->not->toBeNull()
        ->and($extended->actionByName('missing'))->toBeNull()
        ->and($extended->actionProperties())->toHaveCount(1)
        ->and($extended->constraints())->toHaveCount(1)
        ->and($extended->hasCustomView())->toBeTrue()
        ->and($extended->viewProjector())->toBe($projector)
        ->and($extended->allowsDeadlock())->toBeTrue()
        ->and($extended->terminalPredicates())->toHaveCount(1)
        ->and($revertedDeadlock->allowsDeadlock())->toBeFalse();
});

test('Specification validates non-empty and unique names across categories', function () {
    $spec = Specification::define()
        ->action('move', fn(array $s): array => $s)
        ->invariant('safe', fn(): bool => true)
        ->actionProperty('monotonic', fn(): bool => true)
        ->constraint('bound', fn(): bool => true);

    expect(fn() => $spec->action('  ', fn(array $s): array => $s))->toThrow(\InvalidArgumentException::class)
        ->and(fn() => $spec->action('move', fn(array $s): array => $s))->toThrow(\InvalidArgumentException::class)
        ->and(fn() => $spec->invariant('safe', fn(): bool => true))->toThrow(\InvalidArgumentException::class)
        ->and(fn() => $spec->invariant('', fn(): bool => true))->toThrow(\InvalidArgumentException::class)
        ->and(fn() => $spec->actionProperty('monotonic', fn(): bool => true))->toThrow(\InvalidArgumentException::class)
        ->and(fn() => $spec->actionProperty('   ', fn(): bool => true))->toThrow(\InvalidArgumentException::class)
        ->and(fn() => $spec->constraint('bound', fn(): bool => true))->toThrow(\InvalidArgumentException::class)
        ->and(fn() => $spec->constraint('', fn(): bool => true))->toThrow(\InvalidArgumentException::class);
});

test('Specification preserves parameterized over domains and initStates iterables', function () {
    $generator = static function (): \Generator {
        yield ['p' => 0];
        yield ['p' => 1];
    };

    $dynamicOver = fn(array $s): array => [$s['p']];

    $spec = Specification::define()
        ->initStates($generator())
        ->action('pickPair', fn(array $s, array $pair): array => ['pair' => $pair], over: [['a', 1], ['b', 2]])
        ->action('dynamic', fn(array $s, int $val): array => ['p' => $val], over: $dynamicOver);

    expect($spec->initialStates())->toBe([['p' => 0], ['p' => 1]])
        ->and($spec->actionByName('pickPair')?->over)->toBe([['a', 1], ['b', 2]])
        ->and($spec->actionByName('dynamic')?->over)->toBe($dynamicOver);
});
