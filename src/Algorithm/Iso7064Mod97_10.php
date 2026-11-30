<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Algorithm;

/**
 * The ISO/IEC 7064 MOD 97,10 checksum — a standard, country-agnostic **two**-digit
 * check, joining {@see Luhn} and {@see Iso7064Mod11_10} in this namespace as a
 * complete reusable algorithm (docs/development/architecture.md#portability-and-shared-primitives).
 *
 * The decimal expansion is read as one big integer (letters `A`–`Z` become
 * `10`–`35`, while digits stay unchanged) and is valid when that integer is congruent to
 * 1 modulo 97. It is the check the IBAN and the post-2020 Dutch VAT number use, so
 * — like Luhn — it lives here whole, with no per-caller policy. The modulus is
 * folded in digit-by-digit, so arbitrarily long inputs need no big-number type.
 *
 * ## The letter expansion is decimal, and that bounds the guarantee
 *
 * A letter expands to **two decimal digits** while a numeric character stays one,
 * so a substitution that crosses the character classes changes the expanded
 * **width** of the string, not just one position — and the single-substitution
 * detection guarantee does not survive it. Measured over 35,000,000 single-character
 * substitutions:
 *
 *   - 15,586,944 same-class substitutions (digit→digit, letter→letter): **0 missed**;
 *   - 19,413,056 cross-class substitutions (digit↔letter): **298,831 missed**.
 *
 * `checkDigits('A000000Z')` and `checkDigits('A0L0000Z')` are both `85`, and both
 * eight-character payloads validate with it.
 *
 * Callers enforce their scheme's character classes. LEI explicitly mandates this
 * decimal expansion for a mixed alphanumeric body (ISO 17442); that does not give
 * it a universal cross-class substitution detection guarantee. This decimal
 * expansion is distinct from treating the complete payload as a base-36 integer.
 */
final class Iso7064Mod97_10
{
    /**
     * True when $value (payload + its two check digits) satisfies MOD 97,10 —
     * i.e. its decimal expansion is ≡ 1 (mod 97).
     *
     * Reusable guard: an empty string or any character outside `0-9A-Za-z`
     * (base 36) is simply invalid.
     */
    public static function isValid(#[\SensitiveParameter] string $value): bool
    {
        $checksum = self::checksum($value);

        return $checksum !== null && $checksum === 1;
    }

    /**
     * The two check digits that, appended to $payload, make the whole valid.
     *
     * `98 - remainder`, **not** `(98 - remainder) % 97`. The trailing
     * modulus collapses two of the 97 remainder classes — remainder 0 emitted
     * `01` instead of `98`, remainder 1 emitted `00` instead of `97` — and both
     * collapsed forms still satisfy whole-number congruence, so a
     * generate-then-validate round trip accepts them and cannot detect the
     * defect. An external consumer that expects canonical issuance would reject the
     * identifiers built from them.
     *
     * The canonical *generation* range is `02..98`: `01` is never emitted, because
     * a payload+`00` cannot remainder to 97. Note that generation canonicality and
     * mathematical validation are separate questions — `isValid()` tests remainder
     * 1, so the congruent alternatives at the seams (`01` for a canonical `98`,
     * `00` for `97`, `99` for `02`) validate here and in python-stdnum alike, which
     * matches the CFPB's published MOD 97-10 procedure.
     *
     * @param  string  $payload  Base-36 string of the characters preceding the two check digits.
     * @return string A two-character, zero-padded decimal string (`'02'`–`'98'`), or `''` when $payload is not base 36.
     */
    public static function checkDigits(#[\SensitiveParameter] string $payload): string
    {
        $checksum = self::checksum($payload.'00');
        if ($checksum === null) {
            return '';
        }

        return sprintf('%02d', 98 - $checksum);
    }

    /**
     * The MOD 97,10 running remainder, folding each base-36 character into the
     * modulus. A valid number remainders to 1. Null when a character is not
     * base 36 (0-9, A-Z, case-insensitive).
     */
    private static function checksum(#[\SensitiveParameter] string $value): ?int
    {
        if ($value === '') {
            return null;
        }

        $mod = 0;
        $len = strlen($value);
        for ($i = 0; $i < $len; $i++) {
            $ord = ord($value[$i]);
            if ($ord >= 48 && $ord <= 57) {          // 0-9
                $digit = $ord - 48;
                $mod = ($mod * 10 + $digit) % 97;
            } elseif ($ord >= 65 && $ord <= 90) {    // A-Z → 10-35 (two decimal digits)
                $mod = ($mod * 100 + ($ord - 55)) % 97;
            } elseif ($ord >= 97 && $ord <= 122) {   // a-z → 10-35
                $mod = ($mod * 100 + ($ord - 87)) % 97;
            } else {
                return null;
            }
        }

        return $mod;
    }
}
