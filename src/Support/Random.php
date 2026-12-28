<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Support;

use InvalidArgumentException;

/**
 * mulberry32 PRNG — the single seeded deterministic source shared by every
 * `Fakeable` number type, so `fake(seed:)` is reproducible and uniform across
 * the library.
 *
 * The state uses unsigned 32-bit arithmetic. imul32 reproduces JavaScript Math.imul.
 *
 * The seed is masked to uint32 (`& 0xFFFFFFFF`) for JS `ToUint32` parity, so the
 * effective seed space is `0…2³²−1`: `seed` and `seed ± k·2³²` (and negative
 * seeds) produce identical output — `fake(seed: 42)` ≡ `fake(seed: 42 + 2³²)`.
 * The `0xFFFFFFFF` mask exceeds 32-bit `PHP_INT_MAX`, so faker **determinism**
 * (not any validation verdict) assumes a 64-bit `int` build.
 *
 * Reference impl: https://gist.github.com/tommyettinger/46a874533244883189143505d203312c
 *
 * @internal
 */
final class Random
{
    private int $state;

    private ?int $wideCounter = null;

    public function __construct(int $seed)
    {
        $this->state = $seed & 0xFFFFFFFF;
    }

    public function nextFloat(): float
    {
        $this->state = ($this->state + 0x6D2B79F5) & 0xFFFFFFFF;
        $t = $this->state;
        $t = self::imul32($t ^ (($t >> 15) & 0x1FFFF), $t | 1);
        $t = ($t ^ ($t + self::imul32($t ^ (($t >> 7) & 0x1FFFFFF), $t | 61))) & 0xFFFFFFFF;

        return (($t ^ (($t >> 14) & 0x3FFFF)) & 0xFFFFFFFF) / 4294967296;
    }

    /**
     * A uniform integer in the **inclusive** range `[$min, $max]`.
     *
     * The range must be nonempty and its span must fit in an integer.
     * Floating-point spans above 2⁵³ cannot represent every integer.
     *
     * Spans through 2^32 retain the mulberry32 mapping and its pinned
     * seed vectors. Wider spans use the full-cycle sampler described in
     * docs/development/architecture.md#deterministic-generation-and-time. Every
     * successful call advances the narrow stream exactly once.
     *
     * @throws \InvalidArgumentException when the range is empty or its span
     *                                   exceeds `PHP_INT_MAX`
     */
    public function nextInt(int $min, int $max): int
    {
        if ($min > $max) {
            throw new InvalidArgumentException(sprintf(
                'Random::nextInt() needs min <= max, got [%d, %d]: an empty range has no value to draw.',
                $min,
                $max,
            ));
        }

        // $max - $min can overflow before the +1 does, so test on the subtraction
        // itself rather than on the span.
        if ($max - $min === PHP_INT_MAX || ($min < 0 && $max > PHP_INT_MAX + $min)) {
            throw new InvalidArgumentException(sprintf(
                'Random::nextInt() span [%d, %d] exceeds PHP_INT_MAX and cannot be drawn uniformly.',
                $min,
                $max,
            ));
        }

        $span = $max - $min + 1;
        $fraction = $this->nextFloat();
        if ($span <= 4_294_967_296) {
            return (int) floor($fraction * $span) + $min;
        }

        // On eight-byte inputs XXH64 permutes all 64-bit words. Discarding its
        // sign bit gives exactly two copies of every nonnegative PHP integer.
        $this->wideCounter ??= $this->state;
        $last = PHP_INT_MAX - ((PHP_INT_MAX % $span + 1) % $span);
        do {
            $counter = $this->wideCounter;
            $this->wideCounter = $counter === PHP_INT_MAX ? PHP_INT_MIN : $counter + 1;
            $digest = hash('xxh64', pack('J', $counter));
            // Each eight-digit hex word fits a 64-bit PHP int before combining the lower 63 bits.
            $high = intval(substr($digest, 0, 8), 16) & 0x7FFFFFFF;
            $low = intval(substr($digest, 8), 16);
            $candidate = ($high << 32) | $low;
        } while ($candidate > $last);

        return $min + ($candidate % $span);
    }

    /**
     * Equivalent to JavaScript's Math.imul: 32-bit signed integer multiplication
     * with overflow, returning the low 32 bits as an unsigned value here.
     *
     * Split-multiply avoids PHP int64 overflow: (2^32 - 1)^2 ≈ 2^64 would
     * exceed PHP_INT_MAX, so we compute high*low halves separately and only
     * keep the low 32 bits of the sum.
     */
    private static function imul32(int $a, int $b): int
    {
        $a &= 0xFFFFFFFF;
        $b &= 0xFFFFFFFF;
        $low = ($a & 0xFFFF) * $b;
        $high = (($a >> 16) * $b) & 0xFFFF;

        return (($low & 0xFFFFFFFF) + ($high << 16)) & 0xFFFFFFFF;
    }
}
