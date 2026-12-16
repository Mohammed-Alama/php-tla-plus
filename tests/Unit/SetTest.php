<?php

declare(strict_types=1);

use TlaPlusPhp\Exception\UnhashableStateException;
use TlaPlusPhp\Support\Set;
use TlaPlusPhp\Support\StateHasher;

test('Set deduplicates complex elements by content and hashes order-independently', function () {
    $hasher = new StateHasher();

    $a = Set::of([
        ['id' => 1, 'role' => 'writer'],
        ['role' => 'writer', 'id' => 1],
        ['id' => 2, 'role' => 'reader'],
    ]);
    $b = Set::of([
        ['id' => 2, 'role' => 'reader'],
        ['id' => 1, 'role' => 'writer'],
    ]);

    $hashes = Set::of(['b', 'a'])->elementHashes();
    $expectedHashes = [$hasher->hash('a'), $hasher->hash('b')];
    sort($expectedHashes, SORT_STRING);

    expect($a)->toHaveCount(2)
        ->and($a->cardinality())->toBe(2)
        ->and($a->equals($b))->toBeTrue()
        ->and($hasher->hash($a))->toBe($hasher->hash($b))
        ->and($hashes)->toBe(Set::of(['a', 'b'])->elementHashes())
        ->and($hashes)->toBe($expectedHashes)
        ->and($a->contains(['role' => 'reader', 'id' => 2]))->toBeTrue()
        ->and($a->contains(['id' => 3]))->toBeFalse();
});

test('Set operations are immutable and support algebra, filter, map, and quantifiers', function () {
    $s1 = Set::of([1, 2, 3]);
    $s2 = Set::of([2, 3, 4]);

    $added = $s1->add(4);
    $removed = $s1->remove(2);

    expect($s1->cardinality())->toBe(3)
        ->and($added->equals(Set::of([1, 2, 3, 4])))->toBeTrue()
        ->and($removed->equals(Set::of([1, 3])))->toBeTrue()
        ->and($s1->add(2))->toBe($s1)
        ->and($s1->remove(99))->toBe($s1)
        ->and($s1->union($s2)->equals(Set::of([1, 2, 3, 4])))->toBeTrue()
        ->and($s1->intersect($s2)->equals(Set::of([2, 3])))->toBeTrue()
        ->and($s1->diff($s2)->equals(Set::of([1])))->toBeTrue()
        ->and(Set::of([2, 3])->isSubsetOf($s1))->toBeTrue()
        ->and($s2->isSubsetOf($s1))->toBeFalse()
        ->and($s1->filter(fn(int $n): bool => $n >= 2)->equals(Set::of([2, 3])))->toBeTrue()
        ->and($s1->map(fn(int $n): int => $n % 2)->equals(Set::of([0, 1])))->toBeTrue()
        ->and($s1->exists(fn(int $n): bool => $n === 3))->toBeTrue()
        ->and($s1->forall(fn(int $n): bool => $n > 0))->toBeTrue()
        ->and($s1->forall(fn(int $n): bool => $n > 1))->toBeFalse()
        ->and(Set::empty()->isEmpty())->toBeTrue()
        ->and(Set::empty()->forall(fn(): bool => false))->toBeTrue()
        ->and(Set::empty()->exists(fn(): bool => true))->toBeFalse()
        ->and(iterator_to_array($s1))->toBe([1, 2, 3]);
});

test('Set supports nested sets, generators, distinct StateHasher tags, and rejects unhashable elements', function () {
    $hasher = new StateHasher();

    $nested = Set::of([
        Set::of([1, 2]),
        Set::of([2, 1]),
        Set::of([3]),
    ]);

    $generator = (static function (): \Generator {
        yield 'a';
        yield 'b';
        yield 'a';
    })();

    $s1 = Set::of([1, 2]);

    expect($nested)->toHaveCount(2)
        ->and($nested->contains(Set::of([2, 1])))->toBeTrue()
        ->and(Set::of($generator)->toArray())->toBe(['a', 'b'])
        ->and($hasher->hash(Set::empty()))->not->toBe($hasher->hash([]))
        ->and($hasher->hash(Set::of([1, 2])))->not->toBe($hasher->hash([1, 2]))
        ->and(fn() => Set::of([fn(): int => 1]))->toThrow(UnhashableStateException::class, 'Closure')
        ->and(fn() => $s1->add(fn(): int => 1))->toThrow(UnhashableStateException::class, 'Closure')
        ->and(fn() => $s1->remove(fn(): int => 1))->toThrow(UnhashableStateException::class, 'Closure')
        ->and(fn() => $s1->contains(fn(): int => 1))->toThrow(UnhashableStateException::class, 'Closure')
        ->and(fn() => $s1->map(fn(int $n): \Closure => fn(): int => $n))->toThrow(UnhashableStateException::class, 'Closure');
});

test('Set equals is symmetric across differing hashers and empty set algebra holds', function () {
    $s1 = Set::of([1, 2]);
    $sSameCardDiff = Set::of([1, 3]);
    $sDiffCard = Set::of([1, 2, 3]);
    $empty = Set::empty();

    expect($s1->equals($sSameCardDiff))->toBeFalse()
        ->and($s1->equals($sDiffCard))->toBeFalse()
        ->and($empty->union($s1)->equals($s1))->toBeTrue()
        ->and($s1->union($empty)->equals($s1))->toBeTrue()
        ->and($empty->intersect($s1)->isEmpty())->toBeTrue()
        ->and($s1->intersect($empty)->isEmpty())->toBeTrue()
        ->and($empty->diff($s1)->isEmpty())->toBeTrue()
        ->and($s1->diff($empty)->equals($s1))->toBeTrue()
        ->and($empty->isSubsetOf($s1))->toBeTrue()
        ->and($empty->isSubsetOf($empty))->toBeTrue()
        ->and($s1->isSubsetOf($empty))->toBeFalse();

    $anonA = new class {
        public int $x = 1;
    };
    $anonB = new class {
        public int $x = 1;
    };

    $withClassNames = Set::of([$anonA], new StateHasher(includeClassNames: true));
    $withoutClassNames = Set::of([$anonB], new StateHasher(includeClassNames: false));
    $withSameA = Set::of([$anonA], new StateHasher(includeClassNames: false));

    expect($withClassNames->equals($withoutClassNames))->toBeFalse()
        ->and($withoutClassNames->equals($withClassNames))->toBeFalse()
        ->and($withClassNames->equals($withSameA))->toBeTrue()
        ->and($withSameA->equals($withClassNames))->toBeTrue()
        ->and($withClassNames->union($withoutClassNames)->cardinality())->toBe(2)
        ->and($withoutClassNames->union($withClassNames)->cardinality())->toBe(1);
});

test('StateHasher enforces includeClassNames, depthLimit, and cycle detection on Set contents', function () {
    $anonA = new class {
        public int $x = 1;
    };
    $anonB = new class {
        public int $x = 1;
    };

    $noNamesHasher = new StateHasher(includeClassNames: false);
    $withNamesHasher = new StateHasher(includeClassNames: true);

    expect($noNamesHasher->hash(Set::of([$anonA])))->toBe($noNamesHasher->hash(Set::of([$anonB])))
        ->and($noNamesHasher->hash(Set::of([$anonA, $anonB])))->toBe($noNamesHasher->hash(Set::of([$anonA])))
        ->and($withNamesHasher->hash(Set::of([$anonA])))->not->toBe($withNamesHasher->hash(Set::of([$anonB])));

    $zeroDepthHasher = new StateHasher(depthLimit: 0);
    $oneDepthHasher = new StateHasher(depthLimit: 1);
    $twoDepthHasher = new StateHasher(depthLimit: 2);
    $sharedSet = Set::of([1, 2]);

    expect($zeroDepthHasher->hash(Set::empty()))->toBeString()
        ->and(fn() => $zeroDepthHasher->hash(Set::of([42])))->toThrow(UnhashableStateException::class, 'depth')
        ->and($oneDepthHasher->hash(Set::of([42])))->toBeString()
        ->and(fn() => $oneDepthHasher->hash(Set::of([Set::of([1])])))->toThrow(UnhashableStateException::class, 'depth')
        ->and($twoDepthHasher->hash(Set::of([Set::of([1])])))->toBeString()
        ->and($withNamesHasher->hash(['a' => $sharedSet, 'b' => $sharedSet]))
        ->toBe($withNamesHasher->hash(['a' => Set::of([2, 1]), 'b' => Set::of([1, 2])]));

    $node = new \stdClass();
    $cycleSet = Set::of([$node]);
    $node->back = $cycleSet;

    expect(fn() => $withNamesHasher->hash($cycleSet))->toThrow(UnhashableStateException::class, 'circular');
});
