<?php

declare(strict_types=1);

use TlaPlusPhp\Engine\SeededRandomizer;

test('SeededRandomizer normalizes seeds accurately and replays deterministic sequences', function () {
    $default = new SeededRandomizer();
    $zero = new SeededRandomizer(0);

    expect($default->getSeed())->toBe(0)
        ->and([$default->nextInt(0, 1000), $default->nextFloat()])
        ->toBe([$zero->nextInt(0, 1000), $zero->nextFloat()]);

    $r1 = new SeededRandomizer(42);
    $r2 = new SeededRandomizer(42);

    $seq1 = [$r1->nextInt(0, 100), $r1->nextFloat(), $r1->pick(['a' => 'alpha', 'b' => 'beta', 'c' => 'gamma']), $r1->shuffle([1, 2, 3, 4])];
    $seq2 = [$r2->nextInt(0, 100), $r2->nextFloat(), $r2->pick(['a' => 'alpha', 'b' => 'beta', 'c' => 'gamma']), $r2->shuffle([1, 2, 3, 4])];

    expect($r1->getSeed())->toBe(42)
        ->and($seq1)->toBe($seq2);

    $r1->setSeed(42);
    $replayed = [$r1->nextInt(0, 100), $r1->nextFloat(), $r1->pick(['a' => 'alpha', 'b' => 'beta', 'c' => 'gamma']), $r1->shuffle([1, 2, 3, 4])];
    expect($r1->getSeed())->toBe(42)
        ->and($replayed)->toBe($seq1);

    $negFive = new SeededRandomizer(-5);
    $equivalentPositive = new SeededRandomizer(4294967291);
    expect($negFive->getSeed())->toBe(4294967291)
        ->and([$negFive->nextInt(0, 1000), $negFive->nextFloat(), $negFive->nextInt(PHP_INT_MIN, PHP_INT_MAX)])
        ->toBe([$equivalentPositive->nextInt(0, 1000), $equivalentPositive->nextFloat(), $equivalentPositive->nextInt(PHP_INT_MIN, PHP_INT_MAX)]);

    $r1->setSeed(-5);
    expect($r1->getSeed())->toBe(4294967291);

    $seedCases = [
        [PHP_INT_MIN, 0],
        [PHP_INT_MAX, 4294967295],
        [4294967296, 0],
        [4294967338, 42],
        [-4294967296, 0],
    ];

    foreach ($seedCases as [$rawSeed, $expectedNormalized]) {
        $randomizer = new SeededRandomizer($rawSeed);
        expect($randomizer->getSeed())
            ->toBe($expectedNormalized)
            ->toBeGreaterThanOrEqual(0)
            ->toBeLessThanOrEqual(4294967295);
    }
});

test('SeededRandomizer produces distinct sequences for distinct seeds', function () {
    $seeds = [0, 1, 2, 42, 999999];
    $sequences = [];

    foreach ($seeds as $seed) {
        $r = new SeededRandomizer($seed);
        $sequences[] = implode(',', [
            $r->nextInt(0, 1000000),
            $r->nextInt(0, 1000000),
            $r->nextInt(0, 1000000),
            $r->nextFloat(),
        ]);
    }

    expect(count(array_unique($sequences)))->toBe(count($seeds));
});

test('SeededRandomizer::nextInt respects strict [min, max) bounds across 64-bit ranges', function () {
    $r = new SeededRandomizer(123456);

    $ranges = [
        [10, 50, true],
        [-50, -10, true],
        [-25, 25, true],
        [9007199254740993, 9007199254740994, false],
        [9007199254740993, 9007199254740995, true],
        [PHP_INT_MAX - 1024, PHP_INT_MAX, true],
        [PHP_INT_MIN, PHP_INT_MIN + 1024, true],
        [PHP_INT_MIN, PHP_INT_MAX, true],
    ];

    foreach ($ranges as [$min, $max, $expectVariation]) {
        $draws = [];

        for ($i = 0; $i < 25; $i++) {
            $value = $r->nextInt($min, $max);
            expect($value)
                ->toBeInt()
                ->toBeGreaterThanOrEqual($min)
                ->toBeLessThan($max);
            $draws[] = $value;
        }

        if ($expectVariation) {
            expect(count(array_unique($draws)))->toBeGreaterThan(1);
        } else {
            expect(array_unique($draws))->toBe([$min]);
        }
    }
});

test('SeededRandomizer::nextFloat returns varying values in [0.0, 1.0)', function () {
    $r = new SeededRandomizer(99);
    $draws = [];

    for ($i = 0; $i < 25; $i++) {
        $value = $r->nextFloat();
        expect($value)
            ->toBeFloat()
            ->toBeGreaterThanOrEqual(0.0)
            ->toBeLessThan(1.0);
        $draws[] = $value;
    }

    expect(count(array_unique($draws, SORT_NUMERIC)))->toBeGreaterThan(1);
});

test('SeededRandomizer::shuffle handles edge cases, preserves multisets, reindexes, and avoids mutation', function () {
    $r = new SeededRandomizer(77);

    expect($r->shuffle([]))->toBe([])
        ->and($r->shuffle([1]))->toBe([1]);

    $multiset = [1, 2, 2, 3, 3, 3];
    $shuffledMultiset = $r->shuffle($multiset);
    $sortedShuffled = $shuffledMultiset;
    sort($sortedShuffled);
    expect($shuffledMultiset)->toHaveCount(6)
        ->and($sortedShuffled)->toBe($multiset);

    $assoc = ['x' => 'alpha', 'y' => 'beta', 'z' => 'gamma', 'w' => 'delta'];
    $assocCopy = $assoc;
    $shuffledAssoc = $r->shuffle($assoc);

    expect($assoc)->toBe($assocCopy)
        ->and(array_is_list($shuffledAssoc))->toBeTrue()
        ->and(array_keys($shuffledAssoc))->toBe([0, 1, 2, 3]);

    $sortedAssocValues = $shuffledAssoc;
    sort($sortedAssocValues);
    $expectedAssocValues = array_values($assoc);
    sort($expectedAssocValues);
    expect($sortedAssocValues)->toBe($expectedAssocValues);

    $permutations = [];
    foreach ([1, 2, 3, 4, 5] as $seed) {
        $permutations[] = implode(',', (new SeededRandomizer($seed))->shuffle([1, 2, 3, 4, 5, 6]));
    }
    expect(count(array_unique($permutations)))->toBeGreaterThan(1);
});

test('SeededRandomizer handles degenerate bounds, state preservation, pick, and invalid arguments', function () {
    $r1 = new SeededRandomizer(42);
    $r2 = new SeededRandomizer(42);

    expect($r1->nextInt(5, 5))->toBe(5)
        ->and($r1->nextInt(PHP_INT_MIN, PHP_INT_MIN))->toBe(PHP_INT_MIN)
        ->and($r1->nextInt(PHP_INT_MAX, PHP_INT_MAX))->toBe(PHP_INT_MAX)
        ->and([$r1->nextInt(0, 10000), $r1->nextFloat()])
        ->toBe([$r2->nextInt(0, 10000), $r2->nextFloat()]);

    $assocItems = ['first' => 10, 'second' => 20, 'third' => 30];
    $picked = [];
    for ($i = 0; $i < 20; $i++) {
        $choice = $r1->pick($assocItems);
        expect($choice)->toBeIn([10, 20, 30]);
        $picked[] = $choice;
    }

    expect(count(array_unique($picked)))->toBeGreaterThan(1)
        ->and($r1->pick(['only' => 'value']))->toBe('value')
        ->and(fn() => $r1->nextInt(10, 5))->toThrow(\InvalidArgumentException::class)
        ->and(fn() => $r1->pick([]))->toThrow(\InvalidArgumentException::class, 'Cannot pick from an empty array.');
});
