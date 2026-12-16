<?php

declare(strict_types=1);

namespace TlaPlusPhp\Engine;

/**
 * Deterministic linear congruential generator (LCG) for reproducible simulation traces.
 */
final class SeededRandomizer
{
    private const MULTIPLIER = 1664525;
    private const INCREMENT = 1013904223;
    private const MODULUS = 4294967296; // 2^32

    private int $seed;
    private int $state;

    public function __construct(int $seed = 0)
    {
        $normalized = $this->normalize($seed);
        $this->seed = $normalized;
        $this->state = $normalized;
    }

    public function getSeed(): int
    {
        return $this->seed;
    }

    public function setSeed(int $seed): void
    {
        $normalized = $this->normalize($seed);
        $this->seed = $normalized;
        $this->state = $normalized;
    }

    /**
     * Return a deterministic integer in [$min, $max) (or $min when $min === $max).
     */
    public function nextInt(int $min = 0, int $max = PHP_INT_MAX): int
    {
        if ($min > $max) {
            throw new \InvalidArgumentException(sprintf('Minimum (%d) cannot exceed maximum (%d).', $min, $max));
        }

        $this->state = (self::MULTIPLIER * $this->state + self::INCREMENT) % self::MODULUS;

        if ($min === $max) {
            return $min;
        }

        $range = (float) $max - (float) $min;

        return $min + (int) (($this->state / self::MODULUS) * $range);
    }

    public function nextFloat(): float
    {
        $this->state = (self::MULTIPLIER * $this->state + self::INCREMENT) % self::MODULUS;

        return $this->state / self::MODULUS;
    }

    /**
     * @template T
     *
     * @param array<int|string, T> $items
     *
     * @return T
     */
    public function pick(array $items): mixed
    {
        if ($items === []) {
            throw new \InvalidArgumentException('Cannot pick from an empty list.');
        }

        $values = array_values($items);

        return $values[$this->nextInt(0, count($values))];
    }

    /**
     * @template T
     *
     * @param array<int|string, T> $items
     *
     * @return list<T>
     */
    public function shuffle(array $items): array
    {
        $result = array_values($items);
        $count = count($result);

        for ($i = $count - 1; $i > 0; $i--) {
            $j = $this->nextInt(0, $i + 1);
            [$result[$i], $result[$j]] = [$result[$j], $result[$i]];
        }

        return array_values($result);
    }

    private function normalize(int $seed): int
    {
        return ($seed % self::MODULUS + self::MODULUS) % self::MODULUS;
    }
}
