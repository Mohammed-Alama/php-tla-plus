<?php

declare(strict_types=1);

use TlaPlusPhp\Support\Set;
use TlaPlusPhp\Support\Sets;
use TlaPlusPhp\Support\StateHasher;

test('Sets quantifiers and set comprehension work on iterables', function () {
    $items = [1, 2, 3, 4];

    expect(Sets::exists($items, fn(int $n): bool => $n > 3))->toBeTrue()
        ->and(Sets::exists($items, fn(int $n): bool => $n > 10))->toBeFalse()
        ->and(Sets::exists([], fn(): bool => true))->toBeFalse()
        ->and(Sets::forall($items, fn(int $n): bool => $n > 0))->toBeTrue()
        ->and(Sets::forall($items, fn(int $n): bool => $n < 3))->toBeFalse()
        ->and(Sets::forall([], fn(): bool => false))->toBeTrue()
        ->and(Sets::filter($items, fn(int $n): bool => $n % 2 === 0))->toBe([2, 4])
        ->and(Sets::filter([], fn(): bool => true))->toBe([]);
});

test('Sets quantifiers short-circuit evaluation', function () {
    $existsSeen = 0;
    $existsGen = (static function () use (&$existsSeen): \Generator {
        foreach ([1, 2, 3, 4] as $value) {
            $existsSeen++;
            yield $value;
        }
    })();

    $forallSeen = 0;
    $forallGen = (static function () use (&$forallSeen): \Generator {
        foreach ([1, 2, 3, 4] as $value) {
            $forallSeen++;
            yield $value;
        }
    })();

    expect(Sets::exists($existsGen, fn(int $n): bool => $n === 2))->toBeTrue()
        ->and($existsSeen)->toBe(2)
        ->and(Sets::forall($forallGen, fn(int $n): bool => $n < 2))->toBeFalse()
        ->and($forallSeen)->toBe(2);
});

test('Sets cardinality and algebra deduplicate complex elements', function () {
    $a = [['x' => 1, 'y' => 2], ['y' => 2, 'x' => 1]];
    $b = [['x' => 1, 'y' => 2], ['x' => 2, 'y' => 3]];

    $anonA = new class {
        public int $x = 1;
    };
    $anonB = new class {
        public int $x = 1;
    };

    $filterCalls = 0;
    $filtered = Sets::filter(
        [['x' => 1, 'y' => 2], ['y' => 2, 'x' => 1], ['x' => 2, 'y' => 3]],
        function (array $item) use (&$filterCalls): bool {
            $filterCalls++;

            return $item['x'] >= 1;
        },
    );

    expect(Sets::cardinality($a))->toBe(1)
        ->and((new \ReflectionClass(Sets::class))->isInstantiable())->toBeFalse()
        ->and(Sets::cardinality([$anonA, $anonB]))->toBe(2)
        ->and(Sets::cardinality([$anonA, $anonB], new StateHasher(includeClassNames: false)))->toBe(1)
        ->and($filtered)->toBe([['x' => 1, 'y' => 2], ['x' => 2, 'y' => 3]])
        ->and($filterCalls)->toBe(2)
        ->and(Sets::union())->toBe([])
        ->and(Sets::union($a, $b, [['x' => 3, 'y' => 4]]))->toBe([
            ['x' => 1, 'y' => 2],
            ['x' => 2, 'y' => 3],
            ['x' => 3, 'y' => 4],
        ])
        ->and(Sets::intersect($a, $b))->toBe([['x' => 1, 'y' => 2]])
        ->and(Sets::diff($b, $a))->toBe([['x' => 2, 'y' => 3]])
        ->and(Sets::isSubset([['y' => 2, 'x' => 1]], $b))->toBeTrue()
        ->and(Sets::isSubset([['x' => 9]], $b))->toBeFalse();
});

test('Sets::cartesianProduct computes tuples, deduplicates inputs, and handles empty sets', function () {
    $gen = (static function (): \Generator {
        yield 'X';
        yield 'Y';
    })();

    expect(Sets::cartesianProduct())->toBe([])
        ->and(Sets::cartesianProduct(['P1', 'P2'], []))->toBe([])
        ->and(Sets::cartesianProduct(['P1', 'P2'], ['F1', 'F2'], []))->toBe([])
        ->and(Sets::cartesianProduct(['P1', 'P2']))->toBe([['P1'], ['P2']])
        ->and(Sets::cartesianProduct(['P1', 'P2'], ['F1', 'F2']))->toBe([
            ['P1', 'F1'],
            ['P1', 'F2'],
            ['P2', 'F1'],
            ['P2', 'F2'],
        ])
        ->and(Sets::cartesianProduct([1, 2], ['a', 'b'], [true, false]))->toBe([
            [1, 'a', true],
            [1, 'a', false],
            [1, 'b', true],
            [1, 'b', false],
            [2, 'a', true],
            [2, 'a', false],
            [2, 'b', true],
            [2, 'b', false],
        ])
        ->and(Sets::cartesianProduct(
            [['x' => 1, 'y' => 2], ['y' => 2, 'x' => 1]],
            ['A', 'A'],
        ))->toBe([
            [['x' => 1, 'y' => 2], 'A'],
        ])
        ->and(Sets::cartesianProduct(Set::of([1, 2]), $gen))->toBe([
            [1, 'X'],
            [1, 'Y'],
            [2, 'X'],
            [2, 'Y'],
        ]);
});
