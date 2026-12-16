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

final class StateHasherDynamicToArray
{
    /** @param array<int|string, mixed> $data */
    public function __construct(private readonly array $data) {}

    /** @return array<int|string, mixed> */
    public function toArray(): array
    {
        return $this->data;
    }
}

final class StateHasherStaticToArray
{
    public function __construct(public readonly int $value) {}

    /** @return array<string, mixed> */
    public static function toArray(): array
    {
        return ['value' => 0];
    }
}

final class StateHasherOptionalParamToArray
{
    public function __construct(
        private readonly int $value,
        private readonly string $ephemeral = '',
    ) {}

    /** @return array<string, mixed> */
    public function toArray(bool $flag = false): array
    {
        return ['value' => $this->value, 'flag' => $flag];
    }
}

#[\AllowDynamicProperties]
final class StateHasherChildWithDynamic extends StateHasherParent
{
    public function __construct(int $parentSecret)
    {
        parent::__construct($parentSecret);
    }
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
    $m1 = new \DateTime('2026-01-01T12:00:00.123456', new \DateTimeZone('UTC'));
    $m2 = new \DateTime('2026-01-01T12:00:00.123456', new \DateTimeZone('UTC'));

    expect($hasher->hash(StateHasherStatus::Idle))->not->toBe($hasher->hash(StateHasherStatus::Active))
        ->and($hasher->hash(StateHasherRole::Admin))->toBe($hasher->hash(StateHasherRole::Admin))
        ->and($hasher->hash(StateHasherRole::Admin))->not->toBe($hasher->hash(StateHasherRole::Member))
        ->and($hasher->hash(StateHasherRole::Admin))->not->toBe($hasher->hash('admin'))
        ->and($hasher->hash($d1))->toBe($hasher->hash($d2))
        ->and($hasher->hash($d1))->not->toBe($hasher->hash($d3))
        ->and($hasher->hash($m1))->toBe($hasher->hash($m2))
        ->and($hasher->hash($m1))->not->toBe($hasher->hash($d1))
        ->and($hasher->hash(new \DateTimeZone('UTC')))->toBe($hasher->hash(new \DateTimeZone('UTC')))
        ->and($hasher->hash(new \DateTimeZone('UTC')))->not->toBe($hasher->hash(new \DateTimeZone('Europe/London')))
        ->and($hasher->serialize(new \DateTimeZone('UTC')))->toBe('TZ12:DateTimeZone:3:UTC')
        ->and($hasher->serialize($d1))->toStartWith('DT17:DateTimeImmutable:')
        ->and($hasher->hash(new StateHasherToArray('x', 5, 'ephemeral-a')))
        ->toBe($hasher->hash(new StateHasherToArray('x', 5, 'ephemeral-b')))
        ->and($hasher->hash(new StateHasherPrivateToArray(1)))
        ->not->toBe($hasher->hash(new StateHasherPrivateToArray(2)))
        ->and($hasher->hash(new StateHasherParamToArray(1)))
        ->not->toBe($hasher->hash(new StateHasherParamToArray(2)))
        ->and($hasher->hash(new StateHasherStaticToArray(1)))
        ->not->toBe($hasher->hash(new StateHasherStaticToArray(2)))
        ->and($hasher->hash(new StateHasherOptionalParamToArray(1, 'a')))
        ->toBe($hasher->hash(new StateHasherOptionalParamToArray(1, 'b')))
        ->and($hasher->hash(new StateHasherChild(1, 9)))->not->toBe($hasher->hash(new StateHasherChild(2, 9)));
});

test('StateHasher prevents delimiter, locale, and private-vs-dynamic property collisions', function () {
    $hasher = new StateHasher();

    expect($hasher->hash(new StateHasherDynamicToArray(['a=I1,Pb' => 2, 'c' => 3])))
        ->not->toBe($hasher->hash(new StateHasherDynamicToArray(['a' => 1, 'b=I2,Pc' => 3])))
        ->and($hasher->hash(new StateHasherDynamicToArray([2 => 'two', '02' => 'str', 10 => 'ten'])))
        ->toBe($hasher->hash(new StateHasherDynamicToArray([10 => 'ten', '02' => 'str', 2 => 'two'])));

    $dyn1 = new \stdClass();
    $dyn1->{'a=I1,Pb'} = 2;
    $dyn1->c = 3;

    $dyn2 = new \stdClass();
    $dyn2->a = 1;
    $dyn2->{'b=I2,Pc'} = 3;

    expect($hasher->hash($dyn1))->not->toBe($hasher->hash($dyn2))
        ->and($hasher->serialize($dyn1))->toStartWith('O8:stdClass:2:');

    $privA = new StateHasherChildWithDynamic(1);
    $privA->{'StateHasherParent::secret'} = 99;
    $privB = new StateHasherChildWithDynamic(2);
    $privB->{'StateHasherParent::secret'} = 99;

    expect($hasher->hash($privA))->not->toBe($hasher->hash($privB));

    $cHash = $hasher->hash(1.5);
    $previousLocale = setlocale(LC_NUMERIC, '0');
    expect($previousLocale)->not->toBeFalse();

    try {
        setlocale(LC_NUMERIC, 'de_DE.UTF-8', 'fr_FR.UTF-8', 'C');
        expect($hasher->hash(1.5))->toBe($cHash)
            ->and($hasher->serialize(1.5))->toBe('D1.5');
    } finally {
        if (is_string($previousLocale)) {
            setlocale(LC_NUMERIC, $previousLocale);
        }
    }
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

    $zeroHasher = new StateHasher(depthLimit: 0);
    expect($zeroHasher->hash(42))->toBeString()
        ->and(fn() => $zeroHasher->hash([42]))->toThrow(UnhashableStateException::class, 'depth');

    $shallowHasher = new StateHasher(depthLimit: 2);
    expect($shallowHasher->hash(['a' => ['b' => 1]]))->toBeString()
        ->and(fn() => $shallowHasher->hash(['a' => ['b' => ['c' => 1]]]))
        ->toThrow(UnhashableStateException::class, 'depth');

    $hopA = new \stdClass();
    $hopB = new \stdClass();
    $hopA->b = $hopB;
    $hopB->a = $hopA;
    expect(fn() => $hasher->hash($hopA))->toThrow(UnhashableStateException::class, 'circular');

    $selfToArray = new class {
        /** @return array<string, mixed> */
        public function toArray(): array
        {
            return ['self' => $this];
        }
    };
    expect(fn() => $hasher->hash($selfToArray))->toThrow(UnhashableStateException::class, 'circular');

    $generator = (static function (): \Generator {
        yield 1;
    })();
    $fiber = new \Fiber(static fn(): int => 1);
    $weakMap = new \WeakMap();
    $weakTarget = new \stdClass();
    $weakRef = \WeakReference::create($weakTarget);
    $splStorage = new \SplObjectStorage();
    $arrayObj = new \ArrayObject([1, 2]);
    $arrayIter = new \ArrayIterator([1, 2]);
    $splQueue = new \SplQueue();
    $splFixed = new \SplFixedArray(2);
    $splMinHeap = new \SplMinHeap();
    $splPriority = new \SplPriorityQueue();
    $randomizer = new \Random\Randomizer();
    $splFileInfo = new \SplFileInfo(__FILE__);
    $iteratorIter = new \IteratorIterator(new \EmptyIterator());
    $multipleIter = new \MultipleIterator();
    $recursiveIter = new \RecursiveIteratorIterator(new \RecursiveArrayIterator([]));
    $randomEngine = new \Random\Engine\Mt19937(1);
    $hashContext = hash_init('sha256');

    expect(fn() => $hasher->hash($generator))->toThrow(UnhashableStateException::class, 'Generator')
        ->and(fn() => $hasher->hash($fiber))->toThrow(UnhashableStateException::class, 'Fiber')
        ->and(fn() => $hasher->hash($weakMap))->toThrow(UnhashableStateException::class, 'WeakMap')
        ->and(fn() => $hasher->hash($weakRef))->toThrow(UnhashableStateException::class, 'WeakReference')
        ->and(fn() => $hasher->hash($splStorage))->toThrow(UnhashableStateException::class, 'SplObjectStorage')
        ->and(fn() => $hasher->hash($arrayObj))->toThrow(UnhashableStateException::class, 'ArrayObject')
        ->and(fn() => $hasher->hash($arrayIter))->toThrow(UnhashableStateException::class, 'ArrayIterator')
        ->and(fn() => $hasher->hash($splQueue))->toThrow(UnhashableStateException::class, 'SplQueue')
        ->and(fn() => $hasher->hash($splFixed))->toThrow(UnhashableStateException::class, 'SplFixedArray')
        ->and(fn() => $hasher->hash($splMinHeap))->toThrow(UnhashableStateException::class, 'SplMinHeap')
        ->and(fn() => $hasher->hash($splPriority))->toThrow(UnhashableStateException::class, 'SplPriorityQueue')
        ->and(fn() => $hasher->hash($randomizer))->toThrow(UnhashableStateException::class, 'Random\\Randomizer')
        ->and(fn() => $hasher->hash($splFileInfo))->toThrow(UnhashableStateException::class, 'SplFileInfo')
        ->and(fn() => $hasher->hash($iteratorIter))->toThrow(UnhashableStateException::class, 'IteratorIterator')
        ->and(fn() => $hasher->hash($multipleIter))->toThrow(UnhashableStateException::class, 'MultipleIterator')
        ->and(fn() => $hasher->hash($recursiveIter))->toThrow(UnhashableStateException::class, 'RecursiveIteratorIterator')
        ->and(fn() => $hasher->hash($randomEngine))->toThrow(UnhashableStateException::class, 'Random\\Engine\\Mt19937')
        ->and(fn() => $hasher->hash($hashContext))->toThrow(UnhashableStateException::class, 'HashContext')
        ->and(fn() => new StateHasher(depthLimit: -1))->toThrow(\InvalidArgumentException::class);

    if (class_exists(\GMP::class)) {
        $gmp = \gmp_init(42);
        expect(fn() => $hasher->hash($gmp))->toThrow(UnhashableStateException::class, 'GMP');
    }
});

test('StateHasher::containsObject detects objects recursively without failing on cycles', function () {
    $hasher = new StateHasher();
    $cycle = new \stdClass();
    $cycle->self = $cycle;

    $circularArray = [];
    $circularArray[] = &$circularArray;

    expect($hasher->containsObject(['a' => [1, 'x', true]]))->toBeFalse()
        ->and($hasher->containsObject(['a' => [new \stdClass()]]))->toBeTrue()
        ->and($hasher->containsObject($cycle))->toBeTrue()
        ->and(fn() => (new StateHasher(depthLimit: 2))->containsObject($circularArray))
        ->toThrow(UnhashableStateException::class, 'depth');
});
