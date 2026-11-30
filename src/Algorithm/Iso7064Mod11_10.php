<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Algorithm;

/**
 * The ISO/IEC 7064 MOD 11,10 checksum — a standard, country-agnostic
 * single-digit check, joining {@see Luhn} in this namespace as a complete
 * reusable algorithm (docs/development/architecture.md#portability-and-shared-primitives).
 *
 * It runs an alternating mod-11 / mod-10 recurrence over the digits; a number
 * whose trailing check digit is correct yields a running checksum of exactly 1.
 * Used by the German VAT number and many other national schemes, so — like Luhn
 * — it lives here whole, with no per-caller policy.
 */
final class Iso7064Mod11_10
{
    /**
     * True when $digits (payload + trailing check digit) satisfies MOD 11,10.
     *
     * Reusable guard: a non-digit or empty string is simply invalid.
     */
    public static function isValid(#[\SensitiveParameter] string $digits): bool
    {
        if ($digits === '' || ! ctype_digit($digits)) {
            return false;
        }

        return self::checksum($digits) === 1;
    }

    /**
     * The check digit that, appended to $payload, makes the whole valid.
     *
     * @param string $payload Numeric string of the digits preceding the check digit.
     */
    public static function checkDigit(#[\SensitiveParameter] string $payload): int
    {
        $checksum = self::checksum($payload);

        // Mirror the reference `(1 - ((checksum or 10) * 2) % 11) % 10` with a
        // non-negative modulo (PHP's `%` keeps the sign of the dividend).
        return ((1 - (($checksum !== 0 ? $checksum : 10) * 2) % 11) % 10 + 10) % 10;
    }

    /**
     * The MOD 11,10 running checksum. A valid number checksums to 1.
     */
    private static function checksum(#[\SensitiveParameter] string $digits): int
    {
        $check = 5;
        $len = strlen($digits);
        for ($i = 0; $i < $len; $i++) {
            $check = ((($check !== 0 ? $check : 10) * 2) % 11 + (ord($digits[$i]) - 48)) % 10;
        }

        return $check;
    }
}
