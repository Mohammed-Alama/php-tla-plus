<?php

declare(strict_types=1);

namespace TlaPlusPhp\Support;

use TlaPlusPhp\Exception\UnhashableStateException;

/**
 * Deterministic SHA-256 hashing of arbitrary state values for state-space deduplication.
 *
 * Canonicalizes scalars, locale-independent floats, associative/list arrays, enums,
 * dates, and objects across their full class hierarchy while rejecting circular
 * references, closures, resources, opaque internal objects, and states exceeding
 * the configured nesting depth.
 */
final class StateHasher
{
    /** @var list<class-string> */
    private const OPAQUE_INTERNAL_CLASSES = [
        \Generator::class,
        \Fiber::class,
        \WeakMap::class,
        \WeakReference::class,
        \SplObjectStorage::class,
        \ArrayObject::class,
        \ArrayIterator::class,
        \SplDoublyLinkedList::class,
        \SplFixedArray::class,
        \SplHeap::class,
        \SplPriorityQueue::class,
        \Random\Randomizer::class,
        \Random\Engine::class,
        \GMP::class,
        \SplFileInfo::class,
        \IteratorIterator::class,
        \MultipleIterator::class,
        \RecursiveIteratorIterator::class,
        \HashContext::class,
        \SimpleXMLElement::class,
        \DOMNode::class,
        \PDO::class,
        \PDOStatement::class,
        \CurlHandle::class,
        \Socket::class,
    ];

    public function __construct(
        private readonly bool $includeClassNames = true,
        private readonly int $depthLimit = 64,
    ) {
        if ($this->depthLimit < 0) {
            throw new \InvalidArgumentException(sprintf('Depth limit must be non-negative, got %d.', $this->depthLimit));
        }
    }

    public function hash(mixed $state): string
    {
        return hash('sha256', $this->serialize($state));
    }

    public function serialize(mixed $state): string
    {
        $activeObjectIds = [];

        return $this->serializeValue($state, 0, $activeObjectIds);
    }

    public function containsObject(mixed $state): bool
    {
        return $this->scanForObject($state, 0);
    }

    /**
     * @param array<int, true> $activeObjectIds
     */
    private function serializeValue(mixed $value, int $depth, array &$activeObjectIds): string
    {
        if ($depth > $this->depthLimit) {
            throw UnhashableStateException::depthLimitExceeded($this->depthLimit);
        }

        if ($value === null) {
            return 'N';
        }

        if (is_bool($value)) {
            return $value ? 'B1' : 'B0';
        }

        if (is_int($value)) {
            return 'I' . (string) $value;
        }

        if (is_float($value)) {
            return $this->serializeFloat($value);
        }

        if (is_string($value)) {
            return 'S' . (string) strlen($value) . ':' . $value;
        }

        if (is_array($value)) {
            return $this->serializeArray($value, $depth, $activeObjectIds);
        }

        if ($value instanceof \Closure) {
            throw UnhashableStateException::unsupportedType('Closure');
        }

        if ($value instanceof Set) {
            return $this->serializeSet($value, $depth, $activeObjectIds);
        }

        if ($value instanceof \UnitEnum) {
            return 'E' . (string) strlen($value::class) . ':' . $value::class
                . ':' . (string) strlen($value->name) . ':' . $value->name;
        }

        if ($value instanceof \DateTimeInterface) {
            $tzName = $value->getTimezone()->getName();

            return 'DT' . (string) strlen($value::class) . ':' . $value::class
                . ':' . $value->format('Y-m-d\TH:i:s.uP')
                . ':' . (string) strlen($tzName) . ':' . $tzName;
        }

        if ($value instanceof \DateTimeZone) {
            $name = $value->getName();

            return 'TZ' . (string) strlen($value::class) . ':' . $value::class
                . ':' . (string) strlen($name) . ':' . $name;
        }

        if (is_object($value)) {
            if ($this->isOpaqueInternalObject($value)) {
                throw UnhashableStateException::unsupportedType($value::class);
            }

            return $this->serializeObject($value, $depth, $activeObjectIds);
        }

        throw UnhashableStateException::unsupportedType(get_debug_type($value));
    }

    private function serializeFloat(float $value): string
    {
        if (is_nan($value)) {
            return 'DNAN';
        }

        if ($value === INF) {
            return 'DINF';
        }

        if ($value === -INF) {
            return 'D-INF';
        }

        $normalized = $value === 0.0 ? 0.0 : $value;

        return 'D' . sprintf('%.17H', $normalized);
    }

    /**
     * @param array<int|string, mixed> $array
     * @param array<int, true> $activeObjectIds
     */
    private function serializeArray(array $array, int $depth, array &$activeObjectIds): string
    {
        $parts = $this->serializeSortedEntries($array, $depth, $activeObjectIds);

        return 'A' . count($array) . ':' . implode(',', $parts);
    }

    /**
     * @param array<int|string, mixed> $entries
     * @param array<int, true> $activeObjectIds
     *
     * @return list<string>
     */
    private function serializeSortedEntries(array $entries, int $depth, array &$activeObjectIds): array
    {
        uksort($entries, static function (int|string $a, int|string $b): int {
            $aIsInt = is_int($a);
            $bIsInt = is_int($b);
            if ($aIsInt !== $bIsInt) {
                return $aIsInt ? -1 : 1;
            }

            return $aIsInt ? ($a <=> $b) : strcmp((string) $a, (string) $b);
        });

        $parts = [];
        foreach ($entries as $key => $value) {
            $parts[] = $this->serializeValue($key, $depth + 1, $activeObjectIds)
                . '='
                . $this->serializeValue($value, $depth + 1, $activeObjectIds);
        }

        return $parts;
    }

    /**
     * @param array<int, true> $activeObjectIds
     */
    private function serializeSet(Set $set, int $depth, array &$activeObjectIds): string
    {
        $id = spl_object_id($set);
        if (isset($activeObjectIds[$id])) {
            throw UnhashableStateException::circularReference($set::class);
        }

        $activeObjectIds[$id] = true;

        try {
            $unique = [];
            foreach ($set->toArray() as $element) {
                $token = $this->serializeValue($element, $depth + 1, $activeObjectIds);
                $unique[$token] = $token;
            }
        } finally {
            unset($activeObjectIds[$id]);
        }

        $serialized = array_values($unique);
        sort($serialized, SORT_STRING);

        return 'SET' . count($serialized) . ':' . implode(',', $serialized);
    }

    /**
     * @param array<int, true> $activeObjectIds
     */
    private function serializeObject(object $object, int $depth, array &$activeObjectIds): string
    {
        $id = spl_object_id($object);
        if (isset($activeObjectIds[$id])) {
            throw UnhashableStateException::circularReference($object::class);
        }

        $activeObjectIds[$id] = true;

        try {
            $toArrayProperties = $this->extractToArray($object);
            $parts = $toArrayProperties !== null
                ? $this->serializeSortedEntries($toArrayProperties, $depth, $activeObjectIds)
                : $this->serializeReflectedProperties($object, $depth, $activeObjectIds);
        } finally {
            unset($activeObjectIds[$id]);
        }

        $className = $this->includeClassNames ? $object::class : '';

        return 'O' . (string) strlen($className) . ':' . $className . ':' . count($parts) . ':' . implode(',', $parts);
    }

    private function isOpaqueInternalObject(object $object): bool
    {
        foreach (self::OPAQUE_INTERNAL_CLASSES as $class) {
            if ((class_exists($class, false) || interface_exists($class, false)) && $object instanceof $class) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int|string, mixed>|null
     */
    private function extractToArray(object $object): ?array
    {
        if (! method_exists($object, 'toArray')) {
            return null;
        }

        $method = new \ReflectionMethod($object, 'toArray');
        if (! $method->isPublic() || $method->isStatic() || $method->getNumberOfRequiredParameters() > 0) {
            return null;
        }

        $raw = $method->invoke($object);

        return is_array($raw) ? $raw : ['value' => $raw];
    }

    /**
     * @param array<int, true> $activeObjectIds
     *
     * @return list<string>
     */
    private function serializeReflectedProperties(object $object, int $depth, array &$activeObjectIds): array
    {
        /** @var array<string, array{initialized: bool, value: mixed}> $properties */
        $properties = [];

        for ($rc = new \ReflectionObject($object); $rc !== false; $rc = $rc->getParentClass()) {
            foreach ($rc->getProperties() as $property) {
                if ($property->isStatic()) {
                    continue;
                }

                $name = $property->getName();
                if ($property->isPrivate()) {
                    $declaringClass = $property->getDeclaringClass()->getName();
                    $taggedKey = 'priv:' . strlen($declaringClass) . ':' . $declaringClass . '::' . strlen($name) . ':' . $name;
                } else {
                    $taggedKey = 'prop:' . strlen($name) . ':' . $name;
                }

                if (array_key_exists($taggedKey, $properties)) {
                    continue;
                }

                if (! $property->isInitialized($object)) {
                    $properties[$taggedKey] = ['initialized' => false, 'value' => null];
                    continue;
                }

                $properties[$taggedKey] = ['initialized' => true, 'value' => $property->getValue($object)];
            }
        }

        uksort($properties, 'strcmp');

        $parts = [];
        foreach ($properties as $taggedKey => $entry) {
            $serialized = $entry['initialized']
                ? $this->serializeValue($entry['value'], $depth + 1, $activeObjectIds)
                : '!';
            $parts[] = 'P' . (string) strlen($taggedKey) . ':' . $taggedKey . '=' . $serialized;
        }

        return $parts;
    }

    private function scanForObject(mixed $value, int $depth): bool
    {
        if ($depth > $this->depthLimit) {
            throw UnhashableStateException::depthLimitExceeded($this->depthLimit);
        }

        if (is_object($value)) {
            return true;
        }

        if (is_array($value)) {
            foreach ($value as $item) {
                if ($this->scanForObject($item, $depth + 1)) {
                    return true;
                }
            }
        }

        return false;
    }
}
