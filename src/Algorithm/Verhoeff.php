<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Algorithm;

/**
 * The Verhoeff checksum — a genuinely standard, country-agnostic algorithm.
 *
 * Like {@see Luhn} (and unlike {@see Weighted}), Verhoeff is a complete named
 * standard: J. Verhoeff's 1969 dihedral-group-D₅ check, whose multiplication
 * table `d`, position-permutation table `p` and inverse `inv` are all fixed. It
 * detects every single-digit error and every adjacent transposition — the two
 * commonest human mistakes — which a plain mod-10 (Luhn) does not. It lives here
 * whole, ready to be reused verbatim: the Luxembourg matricule
 * ({@see \Stdnum\LU\Matricule}) uses it as its second check digit, and any other
 * Verhoeff-checked number validates through the identical calls.
 *
 * The tables are the canonical ones (identical to python-stdnum's `verhoeff` and
 * stdnum-js); the Luxembourg CCSS reference implementation prints them byte-for-
 * byte identically.
 */
final class Verhoeff
{
    /** Dihedral-group D₅ multiplication table `d[c][x]`. */
    private const D = [
        [0, 1, 2, 3, 4, 5, 6, 7, 8, 9],
        [1, 2, 3, 4, 0, 6, 7, 8, 9, 5],
        [2, 3, 4, 0, 1, 7, 8, 9, 5, 6],
        [3, 4, 0, 1, 2, 8, 9, 5, 6, 7],
        [4, 0, 1, 2, 3, 9, 5, 6, 7, 8],
        [5, 9, 8, 7, 6, 0, 4, 3, 2, 1],
        [6, 5, 9, 8, 7, 1, 0, 4, 3, 2],
        [7, 6, 5, 9, 8, 2, 1, 0, 4, 3],
        [8, 7, 6, 5, 9, 3, 2, 1, 0, 4],
        [9, 8, 7, 6, 5, 4, 3, 2, 1, 0],
    ];

    /** Position-permutation table `p[i mod 8][digit]`. */
    private const P = [
        [0, 1, 2, 3, 4, 5, 6, 7, 8, 9],
        [1, 5, 7, 6, 2, 8, 3, 0, 9, 4],
        [5, 8, 0, 3, 7, 9, 6, 1, 4, 2],
        [8, 9, 1, 6, 0, 4, 3, 5, 2, 7],
        [9, 4, 5, 3, 1, 2, 6, 8, 7, 0],
        [4, 2, 8, 6, 5, 7, 3, 9, 0, 1],
        [2, 7, 9, 3, 8, 0, 6, 4, 1, 5],
        [7, 0, 4, 6, 9, 1, 3, 2, 5, 8],
    ];

    /** Multiplicative inverse in D₅. */
    private const INV = [0, 4, 3, 2, 1, 5, 6, 7, 8, 9];

    /**
     * True when $digits (payload + trailing Verhoeff check digit) is valid.
     *
     * Reusable guard: a non-digit or empty string is simply invalid, so callers
     * that have not already constrained their input still get a safe answer.
     */
    public static function isValid(#[\SensitiveParameter] string $digits): bool
    {
        if ($digits === '' || ! ctype_digit($digits)) {
            return false;
        }

        $c = 0;
        $len = strlen($digits);
        for ($i = 0; $i < $len; $i++) {
            $c = self::D[$c][self::P[$i % 8][ord($digits[$len - 1 - $i]) - 48]];
        }

        return $c === 0;
    }

    /**
     * The check digit that, appended to $payload, makes the whole Verhoeff-valid.
     *
     * The payload digits sit one position further left than they will once the
     * check digit follows, so the permutation index is `(i + 1) mod 8`; the final
     * running value is mapped through the inverse table to the completing digit.
     *
     * @param string $payload Numeric string of the digits preceding the check digit.
     */
    public static function checkDigit(#[\SensitiveParameter] string $payload): int
    {
        $c = 0;
        $len = strlen($payload);
        for ($i = 0; $i < $len; $i++) {
            $c = self::D[$c][self::P[($i + 1) % 8][ord($payload[$len - 1 - $i]) - 48]];
        }

        return self::INV[$c];
    }
}
