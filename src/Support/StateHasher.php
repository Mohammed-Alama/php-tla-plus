<?php

declare(strict_types=1);

namespace TlaPlusPhp\Support;

use TlaPlusPhp\Exception\UnhashableStateException;

/**
 * Deterministic SHA-256 hashing of arbitrary state values for state-space deduplication.
 *
 * Canonicalizes scalars, normalized floats, associative/list arrays, enums, dates,
 * and objects across their full class hierarchy while rejecting circular references,
 * closures, resources, and states exceeding the depth limit.
 */
final class StateHasher
{
    public function __construct(
        private readonly bool $includeClassNames = true,
        private readonly int $depthLimit = 64,
    ) {}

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
        $visitedIds = [];

        return $this->scanForObject($state, $visitedIds);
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

        if ($value instanceof \UnitEnum) {
            return 'E' . $value::class . '::' . $value->name;
        }

        if ($value instanceof \DateTimeInterface) {
            return 'DT' . $value::class . ':' . $value->format('Y-m-d\TH:i:s.uP') . ':' . $value->getTimezone()->getName();
        }

        if (is_object($value)) {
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

        return 'D' . sprintf('%.17G', $normalized);
    }

    /**
     * @param array<int|string, mixed> $array
     * @param array<int, true> $activeObjectIds
     */
    private function serializeArray(array $array, int $depth, array &$activeObjectIds): string
    {
        uksort($array, static function (int|string $a, int|string $b): int {
            $aIsInt = is_int($a);
            $bIsInt = is_int($b);
            if ($aIsInt !== $bIsInt) {
                return $aIsInt ? -1 : 1;
            }

            return $aIsInt ? ($a <=> $b) : strcmp((string) $a, (string) $b);
        });

        $parts = [];
        foreach ($array as $key => $value) {
            $parts[] = $this->serializeValue($key, $depth + 1, $activeObjectIds)
                . '='
                . $this->serializeValue($value, $depth + 1, $activeObjectIds);
        }

        return 'A' . count($array) . ':' . implode(',', $parts);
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
            if ($toArrayProperties !== null) {
                uksort($toArrayProperties, static fn(int|string $a, int|string $b): int => strcmp((string) $a, (string) $b));
                $parts = [];
                foreach ($toArrayProperties as $key => $value) {
                    $parts[] = 'P' . (string) $key . '=' . $this->serializeValue($value, $depth + 1, $activeObjectIds);
                }
            } else {
                $parts = $this->serializeReflectedProperties($object, $depth, $activeObjectIds);
            }
        } finally {
            unset($activeObjectIds[$id]);
        }

        $className = $this->includeClassNames ? $object::class : '';

        return 'O' . $className . ':' . count($parts) . ':' . implode(',', $parts);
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
        if (! $method->isPublic() || $method->getNumberOfRequiredParameters() > 0) {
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

                $key = $property->isPrivate()
                    ? $property->getDeclaringClass()->getName() . '::' . $property->getName()
                    : $property->getName();

                if (array_key_exists($key, $properties)) {
                    continue;
                }

                if (! $property->isInitialized($object)) {
                    $properties[$key] = ['initialized' => false, 'value' => null];
                    continue;
                }

                $properties[$key] = ['initialized' => true, 'value' => $property->getValue($object)];
            }
        }

        uksort($properties, 'strcmp');

        $parts = [];
        foreach ($properties as $key => $entry) {
            $serialized = $entry['initialized']
                ? $this->serializeValue($entry['value'], $depth + 1, $activeObjectIds)
                : '!';
            $parts[] = 'P' . $key . '=' . $serialized;
        }

        return $parts;
    }

    /**
     * @param array<int, true> $visitedIds
     */
    private function scanForObject(mixed $value, array &$visitedIds): bool
    {
        if (is_object($value)) {
            $id = spl_object_id($value);
            if (isset($visitedIds[$id])) {
                return true;
            }
            $visitedIds[$id] = true;

            return true;
        }

        if (is_array($value)) {
            foreach ($value as $item) {
                if ($this->scanForObject($item, $visitedIds)) {
                    return true;
                }
            }
        }

        return false;
    }
}
