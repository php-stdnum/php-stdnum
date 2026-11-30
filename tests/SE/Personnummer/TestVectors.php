<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\SE\Personnummer;

/**
 * Swedish personnummer test corpus. No real personal-ID numbers (GDPR,
 * Privacy and disclosure): the trailing check digit of every valid row is the Luhn (mod-10)
 * digit computed by the algorithm over the ten-digit core, cross-checked against
 * python-stdnum `se/personnummer`. All temporal rows are evaluated at the fixed
 * reference `now = 2026-06-15` (UTC).
 */
final class TestVectors
{
    /**
     * Valid personnummer, ten-digit short form (century resolved
     * most-recent-non-future against `now = 2026-06-15`).
     */
    public const VALID = [
        '8803208472',   // 1988-03-20 (YY=88 > 26 -> 1900s)
        '3012310011',   // 1930-12-31 (YY=30 > 26 -> 1900s)
        '2002290019',   // 2020-02-29 (leap; YY=20 <= 26 -> 2000s)
        '2506010012',   // 2025-06-01 (YY=25 <= 26 -> 2000s)
        '0002290013',   // 2000-02-29 (leap)
        '8901025133',   // 1989-01-02
    ];

    /**
     * Accepted input forms that normalize to the canonical 12-digit resolved
     * value `YYYYMMDDNNNC`: [input, canonical]. Whitespace and `:` are stripped;
     * a `-`/`+` separator and the 10-vs-12-digit length are honoured, and the
     * century is resolved (the `+` marker reads one century older).
     */
    public const NORMALIZES = [
        ['8803208472', '198803208472'],       // bare 10-digit -> 1988
        ['880320-8472', '198803208472'],      // dashed 10-digit -> 1988
        ['880320+8472', '188803208472'],      // plus marker -> one century older, 1888
        ['198803208472', '198803208472'],     // explicit 12-digit
        ['19880320-8472', '198803208472'],    // dashed 12-digit
        ['188803208472', '188803208472'],     // explicit 12-digit, 1888
        ['8803 20 8472', '198803208472'],     // spaces stripped
        [' 8803208472 ', '198803208472'],     // surrounding whitespace
        ['880320:8472', '198803208472'],      // colon stripped
    ];

    /** Valid structure, wrong Luhn check digit -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['8803208473', '8803208474'];

    /** A digit form whose length is not 10 or 12 -> InvalidLength (Validation and typed failures). */
    public const INVALID_LENGTH = ['880320847', '88032084720123'];

    /**
     * A misplaced/wrong separator, a non-digit, a bare 11-digit string (whose
     * fifth-from-last character is not a separator), or empty (nothing to classify)
     * -> InvalidFormat. The character class is checked before length (Validation and typed failures), so
     * `''` is InvalidFormat, not InvalidLength.
     */
    public const INVALID_FORMAT = ['88032084721', '880320*8472', '880320847X', ''];

    /**
     * Luhn-valid but the date does not resolve -> InvalidDate. `5013010011`
     * (month 13) and `8802310014` (Feb 31) are not calendar dates in any century;
     * `209901010018` is the explicit 12-digit year 2099, rejected by future-birth-date rule.
     */
    public const INVALID_DATE = ['5013010011', '8802310014', '209901010018', '170001010016'];
}
