<?php

declare(strict_types=1);

use TlaPlusPhp\Support\Set;
use TlaPlusPhp\Support\Sets;

test('Sets quantifiers and set comprehension work on iterables', function () {
    $items = [1, 2, 3, 4];

    expect(Sets::exists($items, fn(int $n): bool => $n > 3))->toBeTrue()
        ->and(Sets::exists($items, fn(int $n): bool => $n > 10))->toBeFalse()
        ->and(Sets::forall($items, fn(int $n): bool => $n > 0))->toBeTrue()
        ->and(Sets::forall([], fn(): bool => false))->toBeTrue()
        ->and(Sets::filter($items, fn(int $n): bool => $n % 2 === 0))->toBe([2, 4]);
});

test('Sets cardinality and algebra deduplicate complex elements', function () {
    $a = [['x' => 1, 'y' => 2], ['y' => 2, 'x' => 1]];
    $b = [['x' => 1, 'y' => 2], ['x' => 2, 'y' => 3]];

    expect(Sets::cardinality($a))->toBe(1)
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

test('Sets::cartesianProduct computes tuples and handles empty sets', function () {
    $gen = (static function (): \Generator {
        yield 'X';
        yield 'Y';
    })();

    expect(Sets::cartesianProduct())->toBe([])
        ->and(Sets::cartesianProduct(['P1', 'P2'], []))->toBe([])
        ->and(Sets::cartesianProduct(['P1', 'P2']))->toBe([['P1'], ['P2']])
        ->and(Sets::cartesianProduct(['P1', 'P2'], ['F1', 'F2']))->toBe([
            ['P1', 'F1'],
            ['P1', 'F2'],
            ['P2', 'F1'],
            ['P2', 'F2'],
        ])
        ->and(Sets::cartesianProduct(Set::of([1, 2]), $gen))->toBe([
            [1, 'X'],
            [1, 'Y'],
            [2, 'X'],
            [2, 'Y'],
        ]);
});
