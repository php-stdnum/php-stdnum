<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\DK\Cpr;

/**
 * Danish CPR (personnummer) test corpus. No real personal-ID numbers (GDPR,
 * Privacy and disclosure): the CPR carries no check digit (the mod-11 was abandoned in 2007),
 * so every row is a fictional date/century construction — `DDMMYY` + a synthetic
 * 4-digit sequence — cross-checked against python-stdnum `dk/cpr`. All
 * temporal rows are evaluated at the fixed reference `now = 2026-06-15` (UTC).
 */
final class TestVectors
{
    /**
     * Valid CPRs across the century table (the 7th digit + year select the
     * century). None carries a valid mod-11 checksum requirement.
     */
    public const VALID = [
        '2110620578',   // 1962-10-21 (7th digit 0 -> 1900s)
        '2110625578',   // 1862-10-21 (7th digit 5, YY=62>=58 -> 1800s)
        '0101374000',   // 1937-01-01 (7th digit 4, YY=37>=37 -> 1900s)
        '0101009000',   // 2000-01-01 (7th digit 9, YY=00<=36 -> 2000s)
        '2902160001',   // 1916-02-29 (leap)
    ];

    /**
     * The mod-11 check is NOT mandatory (post-2007 numbers exhausted the
     * sequence): these validate although their mod-11 checksum is non-zero
     * (10 and 1 respectively). Enforcing mod-11 would false-negative them.
     */
    public const MOD11_NONZERO_BUT_VALID = ['0101000001', '0101990002'];

    /**
     * Accepted input forms that normalize to the canonical 10-digit value:
     * [input, canonical]. A `-` separator and whitespace are stripped.
     */
    public const NORMALIZES = [
        ['211062-0578', '2110620578'],
        [' 2110620578 ', '2110620578'],
    ];

    /**
     * Sequence `0000` -> InvalidComponent. Every allocation interval CPR-kontoret
     * publishes starts at `0001` or a round thousand, so `0000` falls in none of
     * them. The document states no prohibition in words -- the exclusion is derived
     * from an exhaustive table, which Civil number component and presentation limits records honestly.
     */
    public const SEQUENCE_ZERO = ['0101900000', '2902160000'];

    /** Wrong length -> InvalidLength (short and long). */
    public const INVALID_LENGTH = ['211062557', '21106255780'];

    /** A non-digit or empty value -> InvalidFormat. */
    public const INVALID_FORMAT = ['211062557X', ''];

    /**
     * A non-calendar date or a future birth date -> InvalidDate. `5110625578`
     * (day 51) and `2113625578` (month 13) and `2902000000` (1900-02-29, not a
     * leap year) are not calendar dates; `0101304000` resolves to 2030-01-01,
     * future relative to now = 2026-06-15.
     */
    public const INVALID_DATE = ['5110625578', '2113625578', '2902000001', '0101304000'];
}
