<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\GR\Amka;

/**
 * Greek AMKA test corpus. No real personal-ID numbers (GDPR, Privacy and disclosure) — every
 * valid value is algorithm-constructed (a synthetic DDMMYY + serial completed by
 * its Luhn check digit). Every row is cross-checked against the python-stdnum `gr/amka` oracle.
 */
final class TestVectors
{
    /** Valid AMKA numbers (Luhn-valid, DDMMYY resolving in some century). */
    public const VALID = [
        '01013021512',   // 1930-01-01
        '15038512347',   // 1985-03-15
        '29028000114',   // 1980-02-29 (leap-day boundary)
        '31129900226',   // 1999-12-31
        '01071500332',   // 01-07-15 — resolves as 1915 (century is ambiguous, still valid)
    ];

    /**
     * Accepted input forms that normalize to the canonical 11-digit value:
     * [input, canonical]. Whitespace and `-` are stripped.
     */
    public const NORMALIZES = [
        ['0101 3021 512', '01013021512'],
        ['15-038-512-347', '15038512347'],
    ];

    /** A wrong Luhn check digit -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['01013021513'];

    /** A wrong length -> InvalidLength (short and long). */
    public const INVALID_LENGTH = ['0101302151', '010130215120'];

    /** A non-digit value -> InvalidFormat. */
    public const INVALID_FORMAT = ['0101302151X'];

    /**
     * A DDMMYY prefix that is not a real calendar date in the 1900s or 2000s ->
     * InvalidDate. `29027900116` is 29 Feb of a non-leap year (both 1979 and 2079),
     * `30028500111` is 30 Feb, `00139900112` has month 00, `32018500119` day 32.
     * (python-stdnum reports these as InvalidComponent — the one reason divergence.)
     * Each carries a valid Luhn check digit, so the date is the sole defect.
     */
    public const INVALID_DATE = ['29027900116', '30028500111', '00139900112', '32018500119', '29020500111'];
}
