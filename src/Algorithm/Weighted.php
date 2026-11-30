<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Algorithm;

/**
 * Home of the checksum / verification-algorithm primitives shared across number
 * types. It now sits beside {@see Luhn} (the standard mod-10, added with the
 * Italian Partita IVA); this class is the weighted positional sum RO and PL
 * share.
 *
 * `Weighted` computes only the mechanism every positional-weight checksum starts
 * from — the sum Σ digitᵢ · weightᵢ over the leading digits of a numeric string.
 * It deliberately does **not** know the modulus or how a residue becomes a check
 * digit: those are per-number *policy* (RO reduces mod 11 with residue 10 → 1;
 * PL takes `(10 − sum mod 10) mod 10`). Each number supplies its own weight
 * vector and derivation; folding those divergent tails in here would be the
 * wrong abstraction.
 */
final class Weighted
{
    /**
     * Σ (int) $digits[$i] · $weights[$i] for $i in 0 .. count($weights) − 1.
     *
     * Only the first `count($weights)` characters of $digits are read, so the
     * caller passes the digit run the weights cover (e.g. a CNP's first 12, a
     * PESEL's first 10). No modulus is applied — the raw sum is returned.
     *
     * @param  string     $digits  Numeric string with at least `count($weights)` leading digits.
     * @param  list<int>  $weights Positional weights, one per digit position.
     */
    public static function sum(#[\SensitiveParameter] string $digits, #[\SensitiveParameter] array $weights): int
    {
        $sum = 0;
        foreach ($weights as $i => $weight) {
            $sum += ((int) $digits[$i]) * $weight;
        }

        return $sum;
    }
}
