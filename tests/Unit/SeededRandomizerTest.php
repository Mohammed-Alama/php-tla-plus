<?php

declare(strict_types=1);

use TlaPlusPhp\Engine\SeededRandomizer;

test('SeededRandomizer exposes normalized seed and replays deterministic sequences', function () {
    $r1 = new SeededRandomizer(42);
    $r2 = new SeededRandomizer(42);

    $seq1 = [$r1->nextInt(0, 100), $r1->nextFloat(), $r1->pick(['a' => 'alpha', 'b' => 'beta', 'c' => 'gamma']), $r1->shuffle([1, 2, 3, 4])];
    $seq2 = [$r2->nextInt(0, 100), $r2->nextFloat(), $r2->pick(['a' => 'alpha', 'b' => 'beta', 'c' => 'gamma']), $r2->shuffle([1, 2, 3, 4])];

    expect($r1->getSeed())->toBe(42)
        ->and($seq1)->toBe($seq2);

    $negative = new SeededRandomizer(-5);
    expect($negative->getSeed())->toBeGreaterThanOrEqual(0);

    $r1->setSeed(42);
    $replayed = [$r1->nextInt(0, 100), $r1->nextFloat(), $r1->pick(['a' => 'alpha', 'b' => 'beta', 'c' => 'gamma']), $r1->shuffle([1, 2, 3, 4])];
    expect($r1->getSeed())->toBe(42)
        ->and($replayed)->toBe($seq1);

    $r1->setSeed(-10);
    expect($r1->getSeed())->toBeGreaterThanOrEqual(0);
});

test('SeededRandomizer handles bounds and invalid arguments cleanly', function () {
    $r = new SeededRandomizer(7);

    expect($r->nextInt(5, 5))->toBe(5)
        ->and($r->pick(['only' => 'value']))->toBe('value')
        ->and(fn() => $r->nextInt(10, 5))->toThrow(\InvalidArgumentException::class)
        ->and(fn() => $r->pick([]))->toThrow(\InvalidArgumentException::class);
});
