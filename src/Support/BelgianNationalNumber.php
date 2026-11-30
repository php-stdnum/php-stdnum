<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Support;

/**
 * The check-number-and-century mechanism shared by the two Belgian national
 * numbers — the Rijksregisternummer ({@see \Stdnum\BE\Rrn}) and the BIS number
 * ({@see \Stdnum\BE\Bis}) — which are constructed identically (Royal Decree of
 * 8 February 1991, Art. 4, and its 13 October 1998 amendment): eleven digits
 * whose last two are the {@see Mod97Complement} control over the first nine, and
 * where **the control itself selects the century** — the pre-2000 convention
 * hashes the nine digits, the post-2000 convention prepends a `2`. The two differ
 * by a fixed non-zero offset mod 97 (prepending `2` adds `2·10⁹ ≡ 68 (mod 97)`),
 * so at most one convention matches — never both.
 *
 * Mechanism only (docs/development/architecture.md#portability-and-shared-primitives): this returns the resolved century as a **value**, or
 * `null` when neither convention matches. Everything that differs between the two
 * identifiers stays in each type — the RRN's `00..12` month field versus the
 * BIS's `+20`/`+40` band (the marker that distinguishes them), their date and
 * corroboration policy, and above all **which exception** a checksum failure
 * raises: the caller maps `null` to its own `invalidChecksum`. This is the
 * `CzechoslovakBirthNumber` shape — a shared unit returns a value and lets each
 * caller decide what it means. be.rrn.
 *
 * @internal
 */
final class BelgianNationalNumber
{
    /**
     * The century (`1900` or `2000`) the eleven-digit value's control selects, or
     * `null` when the control matches neither convention (a checksum failure the
     * caller reports in its own vocabulary).
     *
     * Precondition: `$normalized` is eleven decimal digits; the caller validates
     * the format and length first.
     */
    public static function resolveCentury(#[\SensitiveParameter] string $normalized): ?int
    {
        $first9 = substr($normalized, 0, 9);
        $check = (int) substr($normalized, 9, 2);

        if (Mod97Complement::of($first9) === $check) {
            return 1900;
        }
        if (Mod97Complement::of('2'.$first9) === $check) {
            return 2000;
        }

        return null;
    }
}
