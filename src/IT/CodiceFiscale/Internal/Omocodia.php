<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IT\CodiceFiscale\Internal;

/**
 * @internal
 *
 * Omocodia handling. When two people would receive the same Codice Fiscale, the
 * Agenzia delle Entrate disambiguates by replacing numeric positions — right to
 * left — with letters via the fixed map 0→L 1→M 2→N 3→P 4→Q 5→R 6→S 7→T 8→U 9→V,
 * recomputing the check character. The substitution can only touch the seven
 * numeric positions: the two year digits, the two day digits, and the three
 * Belfiore digits.
 *
 * Validation accepts substituted forms directly (the format regex allows the
 * substitute letters and the check character is computed over the actual
 * characters). Extraction, however, must reverse the substitution before
 * decoding the birth date and the Belfiore code — that is what this class does.
 *
 * Residual: each substitutable position is decoded independently, so validation
 * accepts non-contiguous substitution patterns — a substitute letter to the left
 * of a still-numeric position (e.g. `XQZKWY91D08FN05Y`: a letter at the first
 * Belfiore digit with the last two numeric) — which strictly right-to-left real
 * issuance never produces. The check character and the reversed decode stay
 * consistent; this matches the oracle.
 */
final class Omocodia
{
    /**
     * Zero-based positions that may carry a substituted letter: year (6, 7),
     * day (9, 10) and Belfiore digits (12, 13, 14).
     *
     * @var list<int>
     */
    public const NUMERIC_POSITIONS = [6, 7, 9, 10, 12, 13, 14];

    /**
     * Substitute letter → original digit.
     *
     * @var array<string, string>
     */
    private const DECODE = [
        'L' => '0', 'M' => '1', 'N' => '2', 'P' => '3', 'Q' => '4',
        'R' => '5', 'S' => '6', 'T' => '7', 'U' => '8', 'V' => '9',
    ];

    /**
     * Decode one possibly-substituted character to its digit; an ordinary digit
     * (or any non-substitute character) is returned unchanged.
     */
    public static function decodeDigit(#[\SensitiveParameter] string $char): string
    {
        return self::DECODE[$char] ?? $char;
    }

    /**
     * Reverse every omocodia substitution in a 16-character code, yielding the
     * canonical all-numeric form used for decoding. Positions outside the seven
     * numeric slots (name letters, month letter, Belfiore letter, check char)
     * are left untouched.
     */
    public static function canonicalize(#[\SensitiveParameter] string $cf): string
    {
        foreach (self::NUMERIC_POSITIONS as $pos) {
            $cf[$pos] = self::decodeDigit($cf[$pos]);
        }

        return $cf;
    }
}
