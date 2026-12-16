<?php

declare(strict_types=1);

namespace TlaPlusPhp\Support;

/**
 * Static TLA+ set theory and quantifier helpers over plain PHP iterables.
 */
final class Sets
{
    private function __construct() {}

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
        return Set::of($set)->filter($predicate)->toArray();
    }

    /**
     * @param iterable<mixed> ...$sets
     *
     * @return list<mixed>
     */
    public static function union(iterable ...$sets): array
    {
        $hasher = new StateHasher();
        $combined = Set::empty($hasher);
        foreach ($sets as $set) {
            $combined = $combined->union(Set::of($set, $hasher));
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

        $materialized = [];
        foreach ($sets as $set) {
            $items = Set::of($set)->toArray();
            if ($items === []) {
                return [];
            }
            $materialized[] = $items;
        }

        /** @var list<list<mixed>> $tuples */
        $tuples = [[]];

        foreach ($materialized as $items) {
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
