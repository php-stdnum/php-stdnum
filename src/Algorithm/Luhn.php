<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Algorithm;

/**
 * The Luhn (mod-10) checksum — a genuinely standard, IT-agnostic algorithm.
 *
 * Unlike {@see Weighted}, which is only the shared *mechanism* under RO's and
 * PL's divergent country-specific weighted sums, Luhn is a complete named
 * standard (ISO/IEC 7812-1 Annex B): the algorithm, its modulus and its
 * check-digit derivation are all fixed. It therefore lives here whole, ready to
 * be reused verbatim — an Italian Partita IVA, a credit-card PAN and an IMEI all
 * validate through the identical calls, with no per-caller policy to supply.
 *
 * The rule: walking from the rightmost digit, double every second digit and add
 * the digits of each product (equivalently, subtract 9 when a doubled digit
 * exceeds 9); the number is valid when the grand total is a multiple of 10.
 */
final class Luhn
{
    /**
     * True when $digits (payload + trailing check digit) satisfies Luhn mod-10.
     *
     * Reusable guard: a non-digit or empty string is simply invalid, so callers
     * that have not already constrained their input still get a safe answer.
     */
    public static function isValid(#[\SensitiveParameter] string $digits): bool
    {
        if ($digits === '' || ! ctype_digit($digits)) {
            return false;
        }

        return self::sum($digits) % 10 === 0;
    }

    /**
     * The check digit that, appended to $payload, makes the whole Luhn-valid.
     *
     * A trailing '0' placeholder puts the payload's digits at exactly the parity
     * they will occupy once a real check digit follows, so the residue of that
     * sum yields the completing digit directly.
     *
     * @param string $payload Numeric string of the digits preceding the check digit.
     */
    public static function checkDigit(#[\SensitiveParameter] string $payload): int
    {
        return (10 - self::sum($payload.'0') % 10) % 10;
    }

    /**
     * The raw Luhn residue of $digits: the checksum sum taken mod 10.
     *
     * Zero exactly when $digits is Luhn-valid — the basis of {@see isValid()}.
     * Exposed because some national schemes derive their own check digit from
     * this residue rather than completing it to a multiple of ten: the Austrian
     * UID, for instance, takes `(6 - checksum(payload)) mod 10`. This is the
     * direct analogue of python-stdnum's `luhn.checksum()`.
     *
     * @param string $digits Numeric string.
     */
    public static function checksum(#[\SensitiveParameter] string $digits): int
    {
        return self::sum($digits) % 10;
    }

    /**
     * The Luhn sum: double every second digit from the right, casting out 9s.
     */
    private static function sum(#[\SensitiveParameter] string $digits): int
    {
        $sum = 0;
        $len = strlen($digits);
        for ($i = 0; $i < $len; $i++) {
            $d = ord($digits[$len - 1 - $i]) - 48;
            if ($i % 2 === 1) {
                $d *= 2;
                if ($d > 9) {
                    $d -= 9;
                }
            }
            $sum += $d;
        }

        return $sum;
    }
}
