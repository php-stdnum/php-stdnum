<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\PL\Pesel\Internal;

use Stdnum\Algorithm\Weighted;

/**
 * @internal
 *
 * PESEL check-digit algorithm. gov.pl does not publish the formula; it is the
 * Wikipedia weighting, corroborated by the published examples (see the PL
 * source reference):
 *   weights = 1 3 7 9 1 3 7 9 1 3   (over digits d1..d10)
 *   sum     = Σ digit[i] * weight[i]   for i = 0..9   (shared {@see Weighted::sum()})
 *   check   = (10 - (sum mod 10)) mod 10   (the mod-10 wrap yields 0, not 10)
 *   valid iff check == d11
 *
 * The weighted sum is the shared mechanism; the mod-10 "10-minus" derivation is
 * PESEL-specific policy kept here.
 */
final class Checksum
{
    /**
     * @var list<int>
     */
    private const WEIGHTS = [1, 3, 7, 9, 1, 3, 7, 9, 1, 3];

    /**
     * @param string $first10 First 10 digits of a PESEL candidate (numeric, length 10).
     */
    public static function compute(#[\SensitiveParameter] string $first10): int
    {
        return (10 - (Weighted::sum($first10, self::WEIGHTS) % 10)) % 10;
    }

    public static function validate(#[\SensitiveParameter] string $pesel11): bool
    {
        if (strlen($pesel11) !== 11) {
            return false;
        }

        return self::compute(substr($pesel11, 0, 10)) === (int) $pesel11[10];
    }
}
