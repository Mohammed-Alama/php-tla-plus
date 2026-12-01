<?php

declare(strict_types=1);

namespace TlaPlusPhp\Support;

/**
 * Deterministic hashing of arbitrary state values for state-space deduplication.
 *
 * Supports scalars, arrays (recursive), and objects (via public properties or
 * a custom `toArray()` method). Objects are serialized by class name plus their
 * sorted property values so equal states always hash identically regardless of
 * property declaration order.
 */
final class StateHasher
{
    public function __construct(
        private readonly bool $includeClassNames = true,
        private readonly int $depthLimit = 64,
    ) {}

    public function hash(mixed $state): string
    {
        return hash('sha256', $this->serialize($state, 0));
    }

    public function serialize(mixed $state, int $depth): string
    {
        if ($depth > $this->depthLimit) {
            return 'depth_limit_reached';
        }

        $type = gettype($state);

        switch ($type) {
            case 'NULL':
                return 'N';
            case 'boolean':
                return $state ? 'B1' : 'B0';
            case 'integer':
                return 'I' . (string) $state;
            case 'double':
                return 'D' . (string) $state;
            case 'string':
                return 'S' . (string) strlen($state) . ':' . $state;
            case 'array':
                return $this->hashArray($state, $depth);
            case 'object':
                return $this->hashObject($state, $depth);
            default:
                return 'U' . $type;
        }
    }

    private function hashArray(array $array, int $depth): string
    {
        ksort($array);

        $parts = [];
        foreach ($array as $key => $value) {
            $parts[] = $this->serialize($key, $depth + 1) . '=' . $this->serialize($value, $depth + 1);
        }

        return 'A' . count($array) . ':' . implode(',', $parts);
    }

    private function hashObject(object $object, int $depth): string
    {
        $properties = [];

        if (method_exists($object, 'toArray')) {
            $properties = (array) $object->toArray();
        } else {
            $reflection = new \ReflectionObject($object);
            foreach ($reflection->getProperties() as $property) {
                $property->setAccessible(true);
                try {
                    $properties[$property->getName()] = $property->getValue($object);
                } catch (\ReflectionException) {
                    $properties[$property->getName()] = '<inaccessible>';
                }
            }
        }

        ksort($properties);

        $parts = [];
        foreach ($properties as $key => $value) {
            $parts[] = 'P' . $key . '=' . $this->serialize($value, $depth + 1);
        }

        $className = $this->includeClassNames ? get_class($object) : '';
        return 'O' . $className . ':' . count($parts) . ':' . implode(',', $parts);
    }
}
