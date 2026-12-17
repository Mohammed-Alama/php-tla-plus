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

    private int $seed = 0;
    private int $state = 0;

    public function __construct(int $seed = 0)
    {
        if (PHP_INT_SIZE < 8) {
            throw new \RuntimeException('SeededRandomizer requires 64-bit PHP.');
        }

        $this->setSeed($seed);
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
     *
     * Note: The 32-bit LCG state space yields at most 2^32 distinct outputs.
     */
    public function nextInt(int $min = 0, int $max = PHP_INT_MAX): int
    {
        if ($min > $max) {
            throw new \InvalidArgumentException(sprintf('Minimum (%d) cannot exceed maximum (%d).', $min, $max));
        }

        if ($min === $max) {
            return $min;
        }

        $state = $this->advanceState();

        $minLo = $min & 0xFFFFFFFF;
        $maxLo = $max & 0xFFFFFFFF;
        $borrow = $maxLo < $minLo ? 1 : 0;
        $spanLo = ($maxLo - $minLo) & 0xFFFFFFFF;
        $spanHi = ($max >> 32) - ($min >> 32) - $borrow;

        $p1 = $state * ($spanLo >> 16);
        $p0 = $state * ($spanLo & 0xFFFF);
        $lowTerm = ($p1 + ($p0 >> 16)) >> 16;

        $t = ($state * ($spanHi & 0xFFFF)) + $lowTerm;
        $u = ($state * ($spanHi >> 16)) + ($t >> 16);
        $offsetLo = (($u & 0xFFFF) << 16) | ($t & 0xFFFF);
        $offsetHi = $u >> 16;

        $sumLo = $minLo + $offsetLo;
        $resLo = $sumLo & 0xFFFFFFFF;
        $resHi = ($min >> 32) + $offsetHi + ($sumLo >> 32);

        return ($resHi << 32) | $resLo;
    }

    /**
     * Return a deterministic float in [0.0, 1.0).
     */
    public function nextFloat(): float
    {
        return $this->advanceState() / self::MODULUS;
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
            throw new \InvalidArgumentException('Cannot pick from an empty array.');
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

    private function advanceState(): int
    {
        $this->state = (self::MULTIPLIER * $this->state + self::INCREMENT) % self::MODULUS;

        return $this->state;
    }

    private function normalize(int $seed): int
    {
        return ($seed % self::MODULUS + self::MODULUS) % self::MODULUS;
    }
}
