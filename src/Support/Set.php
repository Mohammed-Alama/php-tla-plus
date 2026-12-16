<?php

declare(strict_types=1);

namespace TlaPlusPhp\Support;

/**
 * Immutable content-deduplicated finite mathematical set.
 *
 * Elements are compared and deduplicated structurally via StateHasher so
 * unordered sets such as Set::of(['A', 'B']) and Set::of(['B', 'A']) are equal
 * and produce identical state hashes.
 *
 * @implements \IteratorAggregate<int, mixed>
 */
final class Set implements \Countable, \IteratorAggregate
{
    private readonly StateHasher $hasher;

    /**
     * @param array<string, mixed> $elements
     */
    private function __construct(
        private readonly array $elements,
        ?StateHasher $hasher = null,
    ) {
        $this->hasher = $hasher ?? new StateHasher();
    }

    public static function empty(?StateHasher $hasher = null): self
    {
        return new self([], $hasher);
    }

    /**
     * @param iterable<mixed> $elements
     */
    public static function of(iterable $elements, ?StateHasher $hasher = null): self
    {
        $resolvedHasher = $hasher ?? new StateHasher();
        $indexed = [];

        foreach ($elements as $element) {
            $hash = $resolvedHasher->hash($element);
            if (! array_key_exists($hash, $indexed)) {
                $indexed[$hash] = $element;
            }
        }

        return new self($indexed, $resolvedHasher);
    }

    public function contains(mixed $element): bool
    {
        return array_key_exists($this->hasher->hash($element), $this->elements);
    }

    public function isEmpty(): bool
    {
        return $this->elements === [];
    }

    /**
     * @return int<0, max>
     */
    public function cardinality(): int
    {
        return count($this->elements);
    }

    /**
     * @return int<0, max>
     */
    public function count(): int
    {
        return $this->cardinality();
    }

    public function add(mixed $element): self
    {
        $hash = $this->hasher->hash($element);
        if (array_key_exists($hash, $this->elements)) {
            return $this;
        }

        $next = $this->elements;
        $next[$hash] = $element;

        return new self($next, $this->hasher);
    }

    public function remove(mixed $element): self
    {
        $hash = $this->hasher->hash($element);
        if (! array_key_exists($hash, $this->elements)) {
            return $this;
        }

        $next = $this->elements;
        unset($next[$hash]);

        return new self($next, $this->hasher);
    }

    public function union(self $other): self
    {
        $sameHasher = $this->hasher == $other->hasher;
        $next = $this->elements;
        foreach ($other->elements as $hash => $element) {
            $resolvedHash = $sameHasher ? $hash : $this->hasher->hash($element);
            if (! array_key_exists($resolvedHash, $next)) {
                $next[$resolvedHash] = $element;
            }
        }

        return new self($next, $this->hasher);
    }

    public function intersect(self $other): self
    {
        $sameHasher = $this->hasher == $other->hasher;
        $next = [];
        foreach ($this->elements as $hash => $element) {
            if ($this->otherContains($other, $hash, $element, $sameHasher)) {
                $next[$hash] = $element;
            }
        }

        return new self($next, $this->hasher);
    }

    public function diff(self $other): self
    {
        $sameHasher = $this->hasher == $other->hasher;
        $next = [];
        foreach ($this->elements as $hash => $element) {
            if (! $this->otherContains($other, $hash, $element, $sameHasher)) {
                $next[$hash] = $element;
            }
        }

        return new self($next, $this->hasher);
    }

    public function isSubsetOf(self $other): bool
    {
        $sameHasher = $this->hasher == $other->hasher;
        foreach ($this->elements as $hash => $element) {
            if (! $this->otherContains($other, $hash, $element, $sameHasher)) {
                return false;
            }
        }

        return true;
    }

    public function equals(self $other): bool
    {
        return $this->cardinality() === $other->cardinality()
            && $this->isSubsetOf($other)
            && $other->isSubsetOf($this);
    }

    public function filter(\Closure $predicate): self
    {
        $next = [];
        foreach ($this->elements as $hash => $element) {
            if ((bool) $predicate($element)) {
                $next[$hash] = $element;
            }
        }

        return new self($next, $this->hasher);
    }

    public function map(\Closure $mapper): self
    {
        $mapped = [];
        foreach ($this->elements as $element) {
            $mapped[] = $mapper($element);
        }

        return self::of($mapped, $this->hasher);
    }

    public function exists(\Closure $predicate): bool
    {
        foreach ($this->elements as $element) {
            if ((bool) $predicate($element)) {
                return true;
            }
        }

        return false;
    }

    public function forall(\Closure $predicate): bool
    {
        foreach ($this->elements as $element) {
            if (! (bool) $predicate($element)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<mixed>
     */
    public function toArray(): array
    {
        return array_values($this->elements);
    }

    /**
     * Return canonical sorted element hashes for order-independent serialization.
     *
     * @return list<string>
     */
    public function elementHashes(): array
    {
        $hashes = array_map('strval', array_keys($this->elements));
        sort($hashes, SORT_STRING);

        return $hashes;
    }

    public function getIterator(): \Traversable
    {
        return new \ArrayIterator($this->toArray());
    }

    private function otherContains(self $other, string $hash, mixed $element, bool $sameHasher): bool
    {
        return $sameHasher
            ? array_key_exists($hash, $other->elements)
            : $other->contains($element);
    }
}
