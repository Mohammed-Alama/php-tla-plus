<?php

declare(strict_types=1);

namespace TlaPlusPhp\Engine;

/**
 * A custom pseudo-random number generator based on a linear congruential generator (LCG).
 *
 * Accepts an integer seed so any sequence of randomized actions can be perfectly
 * replicated across runs — essential for deterministic model-checking traces.
 */
final class SeededRandomizer
{
    private const MULTIPLIER = 1664525;
    private const INCREMENT = 1013904223;
    private const MODULUS = 4294967296; // 2^32

    private int $state;

    public function __construct(int $seed = 0)
    {
        $this->state = $this->normalize($seed);
    }

    public function setSeed(int $seed): void
    {
        $this->state = $this->normalize($seed);
    }

    public function nextInt(int $min = 0, int $max = PHP_INT_MAX): int
    {
        $this->state = (self::MULTIPLIER * $this->state + self::INCREMENT) % self::MODULUS;

        if ($min === $max) {
            return $min;
        }

        $range = $max - $min;
        return $min + (int) (($this->state / self::MODULUS) * $range);
    }

    public function nextFloat(): float
    {
        $this->state = (self::MULTIPLIER * $this->state + self::INCREMENT) % self::MODULUS;

        return $this->state / self::MODULUS;
    }

    /**
     * Pick one element from a non-empty list using the seeded generator.
     */
    public function pick(array $items): mixed
    {
        if ([] === $items) {
            throw new \InvalidArgumentException('Cannot pick from an empty list.');
        }

        return $items[$this->nextInt(0, count($items))];
    }

    /**
     * Shuffle a copy of the given array deterministically using Fisher-Yates.
     */
    public function shuffle(array $items): array
    {
        $result = array_values($items);
        $count = count($result);

        for ($i = $count - 1; $i > 0; $i--) {
            $j = $this->nextInt(0, $i + 1);
            [$result[$i], $result[$j]] = [$result[$j], $result[$i]];
        }

        return $result;
    }

    private function normalize(int $seed): int
    {
        return ($seed % self::MODULUS + self::MODULUS) % self::MODULUS;
    }
}
