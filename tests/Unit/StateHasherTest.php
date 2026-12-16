<?php

declare(strict_types=1);

use TlaPlusPhp\Exception\UnhashableStateException;
use TlaPlusPhp\Support\StateHasher;

enum StateHasherStatus
{
    case Idle;
    case Active;
}

enum StateHasherRole: string
{
    case Admin = 'admin';
    case Member = 'member';
}

class StateHasherParent
{
    private int $secret;

    public function __construct(int $secret)
    {
        $this->secret = $secret;
    }
}

final class StateHasherChild extends StateHasherParent
{
    private int $secret;

    public function __construct(int $parentSecret, int $childSecret)
    {
        parent::__construct($parentSecret);
        $this->secret = $childSecret;
    }
}

final class StateHasherToArray
{
    public function __construct(
        private readonly string $id,
        private readonly int $count,
        private readonly string $ephemeral = '',
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['count' => $this->count, 'id' => $this->id];
    }
}

final class StateHasherPrivateToArray
{
    public function __construct(public readonly int $value) {}

    /** @return array<string, mixed> */
    private function toArray(): array
    {
        return ['value' => 0];
    }
}

final class StateHasherParamToArray
{
    public function __construct(public readonly int $value) {}

    /** @return array<string, mixed> */
    public function toArray(int $flag): array
    {
        return ['value' => $flag];
    }
}

final class StateHasherUninitialized
{
    public ?string $value;
}

final class StateHasherWithStatic
{
    public static int $counter = 1;

    public function __construct(public readonly int $id) {}
}

test('StateHasher hashes scalars, negative zero, NaN, and infinity deterministically', function () {
    $hasher = new StateHasher();

    expect($hasher->hash(null))->not->toBe($hasher->hash(false))
        ->and($hasher->hash(0))->not->toBe($hasher->hash('0'))
        ->and($hasher->hash(0))->not->toBe($hasher->hash(0.0))
        ->and($hasher->hash(-0.0))->toBe($hasher->hash(0.0))
        ->and($hasher->hash(NAN))->toBe($hasher->hash(NAN))
        ->and($hasher->hash(INF))->not->toBe($hasher->hash(-INF))
        ->and($hasher->hash('a:b'))->not->toBe($hasher->hash('a'));
});

test('StateHasher ignores associative key order while preserving list order and mixed key types', function () {
    $hasher = new StateHasher();

    expect($hasher->hash(['a' => 1, 'b' => 2]))->toBe($hasher->hash(['b' => 2, 'a' => 1]))
        ->and($hasher->hash([1, 2]))->not->toBe($hasher->hash([2, 1]))
        ->and($hasher->hash([1 => 'int', '01' => 'str']))->toBe($hasher->hash(['01' => 'str', 1 => 'int']))
        ->and($hasher->hash([1 => 'a']))->not->toBe($hasher->hash(['01' => 'a']))
        ->and($hasher->serialize(['b' => 1, 10 => 'ten', 2 => 'two', 'a' => 0]))
        ->toBe('A4:I2=S3:two,I10=S3:ten,S1:a=I0,S1:b=I1');
});

test('StateHasher handles enums, DateTimeInterface, toArray objects, and private inherited properties', function () {
    $hasher = new StateHasher();

    $d1 = new \DateTimeImmutable('2026-01-01T12:00:00.123456', new \DateTimeZone('UTC'));
    $d2 = new \DateTimeImmutable('2026-01-01T12:00:00.123456', new \DateTimeZone('UTC'));
    $d3 = new \DateTimeImmutable('2026-01-01T12:00:00.123456', new \DateTimeZone('Europe/London'));

    expect($hasher->hash(StateHasherStatus::Idle))->not->toBe($hasher->hash(StateHasherStatus::Active))
        ->and($hasher->hash(StateHasherRole::Admin))->toBe($hasher->hash(StateHasherRole::Admin))
        ->and($hasher->hash(StateHasherRole::Admin))->not->toBe($hasher->hash(StateHasherRole::Member))
        ->and($hasher->hash(StateHasherRole::Admin))->not->toBe($hasher->hash('admin'))
        ->and($hasher->hash($d1))->toBe($hasher->hash($d2))
        ->and($hasher->hash($d1))->not->toBe($hasher->hash($d3))
        ->and($hasher->hash(new StateHasherToArray('x', 5, 'ephemeral-a')))
        ->toBe($hasher->hash(new StateHasherToArray('x', 5, 'ephemeral-b')))
        ->and($hasher->hash(new StateHasherPrivateToArray(1)))
        ->not->toBe($hasher->hash(new StateHasherPrivateToArray(2)))
        ->and($hasher->hash(new StateHasherParamToArray(1)))
        ->not->toBe($hasher->hash(new StateHasherParamToArray(2)))
        ->and($hasher->hash(new StateHasherChild(1, 9)))->not->toBe($hasher->hash(new StateHasherChild(2, 9)));
});

test('StateHasher distinguishes uninitialized typed properties from null and skips static properties', function () {
    $hasher = new StateHasher();

    $uninitialized = new StateHasherUninitialized();
    $initializedNull = new StateHasherUninitialized();
    $initializedNull->value = null;

    expect($hasher->hash($uninitialized))->toBeString()
        ->and($hasher->hash($uninitialized))->not->toBe($hasher->hash($initializedNull));

    StateHasherWithStatic::$counter = 1;
    $withStatic = new StateHasherWithStatic(7);
    $initialHash = $hasher->hash($withStatic);
    StateHasherWithStatic::$counter = 99;

    expect($hasher->hash($withStatic))->toBe($initialHash);
});

test('StateHasher allows shared DAG references and supports includeClassNames option', function () {
    $shared = new \stdClass();
    $shared->value = 42;

    $dag = ['left' => $shared, 'right' => $shared];
    $separate = ['left' => clone $shared, 'right' => clone $shared];

    $hasher = new StateHasher();
    expect($hasher->hash($dag))->toBe($hasher->hash($separate));

    $anonA = new class {
        public int $x = 1;
    };
    $anonB = new class {
        public int $x = 1;
    };

    expect((new StateHasher(includeClassNames: true))->hash($anonA))
        ->not->toBe((new StateHasher(includeClassNames: true))->hash($anonB))
        ->and((new StateHasher(includeClassNames: false))->hash($anonA))
        ->toBe((new StateHasher(includeClassNames: false))->hash($anonB));
});

test('StateHasher throws UnhashableStateException on cycles, closures, resources, and exceeded depth', function () {
    $hasher = new StateHasher();

    $cycle = new \stdClass();
    $cycle->self = $cycle;

    expect(fn() => $hasher->hash($cycle))->toThrow(UnhashableStateException::class, 'circular')
        ->and(fn() => $hasher->hash(['fn' => fn() => 1]))->toThrow(UnhashableStateException::class, 'Closure');

    $stream = fopen('php://memory', 'r');
    expect($stream)->not->toBeFalse();

    try {
        expect(fn() => $hasher->hash(['res' => $stream]))->toThrow(UnhashableStateException::class, 'resource');
    } finally {
        if (is_resource($stream)) {
            fclose($stream);
        }
    }

    $shallowHasher = new StateHasher(depthLimit: 2);
    expect(fn() => $shallowHasher->hash(['a' => ['b' => ['c' => 1]]]))
        ->toThrow(UnhashableStateException::class, 'depth');
});

test('StateHasher::containsObject detects objects recursively without failing on cycles', function () {
    $hasher = new StateHasher();
    $cycle = new \stdClass();
    $cycle->self = $cycle;

    expect($hasher->containsObject(['a' => [1, 'x', true]]))->toBeFalse()
        ->and($hasher->containsObject(['a' => [new \stdClass()]]))->toBeTrue()
        ->and($hasher->containsObject($cycle))->toBeTrue();
});
