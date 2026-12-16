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

    expect($a)->toHaveCount(2)
        ->and($a->cardinality())->toBe(2)
        ->and($a->equals($b))->toBeTrue()
        ->and($hasher->hash($a))->toBe($hasher->hash($b))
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

    expect($nested)->toHaveCount(2)
        ->and($nested->contains(Set::of([2, 1])))->toBeTrue()
        ->and(Set::of($generator)->toArray())->toBe(['a', 'b'])
        ->and($hasher->hash(Set::empty()))->not->toBe($hasher->hash([]))
        ->and($hasher->hash(Set::of([1, 2])))->not->toBe($hasher->hash([1, 2]))
        ->and(fn() => Set::of([fn(): int => 1]))->toThrow(UnhashableStateException::class, 'Closure');
});
