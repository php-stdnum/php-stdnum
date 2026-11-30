<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\LU\Matricule;

/**
 * Luxembourg matricule test corpus. No real personal-ID numbers (GDPR, Privacy and disclosure).
 * python-stdnum has no module for this number, so there is no differential oracle:
 * the algorithm (CCSS/CTIE reference + verified illustrative numbers) is truth,
 * the RO-CNP approach (docs/reference/lu.md#lu-matricule-provenance). The valid rows are published illustrative
 * matricules (fictional subjects) plus algorithm-constructed boundaries. All
 * temporal rows are evaluated at the fixed reference `now = 2026-06-15` (UTC).
 */
final class TestVectors
{
    /** Valid matricules (all past birth dates, both check digits valid). */
    public const VALID = [
        '1893120105732',   // 1893-12-01 (DG TAXUD FS-TIN v7.00 sample for Luxembourg)
        '2001010134861',   // 2001-01-01 (algorithm-constructed, serial 348)
        '2000022961729',   // 2000-02-29 (leap-day boundary, valid; algorithm-constructed, serial 617)
        '1990071512363',   // 1990-07-15 (algorithm-constructed recent past)
    ];

    /**
     * Accepted input forms that normalize to the canonical 13-digit value:
     * [input, canonical]. Whitespace and `-` are stripped.
     */
    public const NORMALIZES = [
        ['2001 0101 3486 1', '2001010134861'],
        ['1990-0715-1236-3', '1990071512363'],
    ];

    /**
     * Wrong check digit -> InvalidChecksum. `1893120105702` corrupts the Luhn
     * `C1` (3 -> 0); `1893120105733` corrupts the Verhoeff `C2` (2 -> 3). Each
     * leaves the other check digit correct, proving both are enforced.
     */
    public const INVALID_CHECKSUM = ['1893120105702', '1893120105733'];

    /**
     * Wrong length -> InvalidLength. `18931201056` is eleven digits whose check
     * digit fits neither series of the historical (pre-2014) personal matricule;
     * `18931201057`, whose check digit does fit, is that declared class instead
     * (tests/Registry/UnsupportedIdentifierClassTest.php). The others are 12 and
     * 14 digits.
     */
    public const INVALID_LENGTH = ['18931201056', '189312010573', '18931201057322'];

    /** A non-digit value -> InvalidFormat. */
    public const INVALID_FORMAT = ['189312010573X'];

    /**
     * A date that cannot exist -> InvalidDate (at now = 2026-06-15). Règlement grand-ducal
     * du 28 novembre 2013, Art. 1er: the year is the year of birth or, when that is unknown,
     * «l'année de saisie»; the month and the day are the birth month and day, 00 when unknown.
     * So: `2030010150726` and `2027010142112`, a year after the current one (no birth and no
     * entry has happened in it); `2025023042172` and `2025043142148`, 30 February and
     * 31 April, a day those months never have; `0000010142169`, year 0000, which the Gregorian
     * calendar of Art. 3 does not have. Check digits valid, so the date is the sole defect.
     */
    public const INVALID_DATE = ['2030010150726', '2027010142112', '2025023042172', '2025043142148', '0000010142169'];

    /**
     * Valid only as a value whose year is the year of entry (Art. 1er: «lorsque l'année de
     * naissance est inconnue, la composante a) indique l'année de saisie»), at now =
     * 2026-06-15: a known month and day later in the current year — 2026-06-16, 2026-09-20,
     * 2026-12-31 — or 29 February of a common year — 1985, 1900, 2025, 2026 — which no birth
     * date has, but a person born on a 29 February in an unknown year entered in such a year
     * does. Neither reads as a complete birth date, so each earns the checksum alone.
     */
    public const YEAR_OF_ENTRY_ONLY = ['2026061642108', '2026092042112', '2026123142134', '1985022950767', '1900022942126', '2025022942106', '2026022942197'];

    /**
     * An unknown birth month or day is written 00. Règlement grand-ducal du 28 novembre
     * 2013, Art. 1er: «lorsque le mois de naissance est inconnu, la composante b) indique
     * deux zéros et lorsque le jour de naissance est inconnu, la composante c) indique deux
     * zéros». Check digits computed by an independent Luhn + Verhoeff implementation that
     * reproduces the published and constructed vectors above. Valid at the test's `now`
     * (2026-06-15): month and day unknown; the day unknown; the month unknown with a known
     * day; and the current year with both unknown, with its current month and the day
     * unknown, and with a later month — July, December — and the day unknown: only a year
     * after the current one is a future date.
     */
    public const UNKNOWN_MONTH_OR_DAY = ['1985000012375', '1985030045680', '1950001578993', '2020000010185', '2026000012366', '2026060012300', '2026070012399', '2026120042104'];

    /**
     * Still InvalidDate with the 00 convention: month 13; day 32 with the month unknown;
     * 1985-02-30 (a known month and day must be a day that month has); 2030 and 2027 with
     * both unknown, and January 2027 with the day unknown — years after the current one
     * (2026).
     */
    public const INVALID_DATE_WITH_UNKNOWNS = ['1985130012323', '1985003212392', '1985023012399', '2030000012300', '2027000042130', '2027010042129'];

    /**
     * Complete dates at the edges the 00 convention borders: 1985-01-15 (a known month of
     * 1, which must count as known) and 1985-03-31 (a known day of 31, the largest day the
     * field allows); 2024-02-29, 29 February of a leap year; and 2026-03-01, a date of the
     * current year before now = 2026-06-15. Each reads as a complete birth date. Check
     * digits computed by the same independent Luhn + Verhoeff implementation, which
     * reproduces every vector above.
     */
    public const COMPLETE_DATE_EDGES = ['1985011500173', '1985033100154', '2024022942114', '2026030142105'];

    /**
     * 2026-01-20, complete: later in the year at a `now` early in January 2026, so valid
     * only as a year of entry then; a complete birth date from 20 January on. Same
     * construction.
     */
    public const JANUARY_2026_20 = '2026012000191';

    /** 2027-01-01, complete: the first day of the year after 2026. Same construction. */
    public const JANUARY_2027_01 = '2027010142112';

    /** 2026-12-31, complete: the last day of 2026. Same construction. */
    public const DECEMBER_2026_31 = '2026123142134';

    /** 2026-00-31: the month unknown, the 31st known. Same construction. */
    public const MONTH_UNKNOWN_DAY_31 = '2026003142174';
}
