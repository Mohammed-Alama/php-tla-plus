<?php

declare(strict_types=1);

namespace TlaPlusPhp\Support;

/**
 * Static TLA+ set theory and quantifier helpers over plain PHP iterables.
 */
final class Sets
{
    /**
     * @param iterable<mixed> $set
     */
    public static function exists(iterable $set, \Closure $predicate): bool
    {
        foreach ($set as $item) {
            if ((bool) $predicate($item)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param iterable<mixed> $set
     */
    public static function forall(iterable $set, \Closure $predicate): bool
    {
        foreach ($set as $item) {
            if (! (bool) $predicate($item)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param iterable<mixed> $set
     *
     * @return int<0, max>
     */
    public static function cardinality(iterable $set, ?StateHasher $hasher = null): int
    {
        return Set::of($set, $hasher)->cardinality();
    }

    /**
     * @param iterable<mixed> $set
     *
     * @return list<mixed>
     */
    public static function filter(iterable $set, \Closure $predicate): array
    {
        $result = [];
        foreach ($set as $item) {
            if ((bool) $predicate($item)) {
                $result[] = $item;
            }
        }

        return $result;
    }

    /**
     * @param iterable<mixed> ...$sets
     *
     * @return list<mixed>
     */
    public static function union(iterable ...$sets): array
    {
        $combined = Set::empty();
        foreach ($sets as $set) {
            $combined = $combined->union(Set::of($set));
        }

        return $combined->toArray();
    }

    /**
     * @param iterable<mixed> $a
     * @param iterable<mixed> $b
     *
     * @return list<mixed>
     */
    public static function intersect(iterable $a, iterable $b): array
    {
        return Set::of($a)->intersect(Set::of($b))->toArray();
    }

    /**
     * @param iterable<mixed> $a
     * @param iterable<mixed> $b
     *
     * @return list<mixed>
     */
    public static function diff(iterable $a, iterable $b): array
    {
        return Set::of($a)->diff(Set::of($b))->toArray();
    }

    /**
     * @param iterable<mixed> $subset
     * @param iterable<mixed> $superset
     */
    public static function isSubset(iterable $subset, iterable $superset): bool
    {
        return Set::of($subset)->isSubsetOf(Set::of($superset));
    }

    /**
     * @param iterable<mixed> ...$sets
     *
     * @return list<list<mixed>>
     */
    public static function cartesianProduct(iterable ...$sets): array
    {
        if ($sets === []) {
            return [];
        }

        /** @var list<list<mixed>> $tuples */
        $tuples = [[]];

        foreach ($sets as $set) {
            $items = is_array($set) ? array_values($set) : iterator_to_array($set, false);
            if ($items === []) {
                return [];
            }

            $expanded = [];
            foreach ($tuples as $tuple) {
                foreach ($items as $item) {
                    $expanded[] = [...$tuple, $item];
                }
            }
            $tuples = $expanded;
        }

        return $tuples;
    }
}
