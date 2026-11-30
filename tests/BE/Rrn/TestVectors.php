<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\BE\Rrn;

/**
 * Belgian Rijksregisternummer (RRN / NN / NISS) test corpus. No real
 * personal-ID numbers (GDPR, Privacy and disclosure): the 2 check digits of every valid row
 * are the `97 − (first9 mod 97)` control computed by the algorithm (with the `2`
 * prefix for 2000+ births), cross-checked against python-stdnum `be/nn`. All
 * temporal rows are evaluated at the fixed reference `now = 2026-06-15` (UTC).
 */
final class TestVectors
{
    /**
     * Valid RRNs: full past dates, plus the TI000/CBSS incomplete-date forms
     * where an unknown month and/or day is encoded as `00`. Check digits are the
     * algorithm's `97 − (first9 mod 97)` control (the doc examples' printed keys
     * are merely illustrative, so these use structurally identical synthetics
     * with a real control).
     */
    public const VALID = [
        '85073051927',   // 1985-07-30, 1900s convention, counter 519
        '17073091575',   // 2017-07-30, 2000s convention (prepend 2 before mod-97)
        '50000103317',   // MM=00, DD=01: month unknown (TI000 fictitious "01 00") -> valid
        '40000031738',   // MM=00, DD=00: year-only known (TI000 "40 00 00 …" form), order number 317 -> valid
        '85070000682',   // MM=07, DD=00: day unknown but month known -> valid
    ];

    /**
     * Accepted input forms that normalize to the canonical 11-digit value:
     * [input, canonical]. Dots, dashes and whitespace are stripped.
     */
    public const NORMALIZES = [
        ['85.07.30-519.27', '85073051927'],
        ['85 07 30 519 27', '85073051927'],
        ['  85073051927 ', '85073051927'],
    ];

    /** Valid structure, neither century's check digits match -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['12345678901', '85073051999'];

    /** Wrong length -> InvalidLength (short and long). */
    public const INVALID_LENGTH = ['8507305192', '850730519273'];

    /** A non-digit, empty, or the all-zero value -> InvalidFormat. */
    public const INVALID_FORMAT = ['8507305192X', '', '00000000000'];

    /**
     * InvalidComponent: a month field out of 0..12, or a counter (numéro d'ordre)
     * outside the TI000 assignable range. TI000 / the CBSS manual assign the
     * counter "de 001 à 997 pour un homme et de 002 à 998 pour une femme", so `000`
     * and `999` are never assignable. Every row has a valid mod-97
     * control, so before these rules it was accepted.
     *
     * A month above 12 is the **BIS register's** `+20`/`+40` offset form — the BIS
     * number is a **distinct identifier** (the NISS/INSZ union is RRN *or* BIS),
     * out of scope for this RRN validator, so it is `InvalidComponent` by scope,
     * not an RRN false negative. `99323103410` (month 32 = day+20)
     * and `99523103354` (month 52 = day+40) are checksum-valid BIS-shaped
     * boundaries; both encode 2099 and are evaluated at `now = 2100-01-01`, so they
     * are unambiguously synthetic.
     */
    public const INVALID_COMPONENT = [
        '50130103311',   // month 13 (>12)
        '50200103360',   // month 20 (the +20 marker, >12)
        '99323103410',   // month 32 — BIS +20 offset form, out of scope
        '99523103354',   // month 52 — BIS +40 offset form, out of scope
        '85073000061',   // counter 000 — below the assignable range
        '85073099932',   // counter 999 — above the assignable range
    ];

    /**
     * InvalidDate. `50023003334` encodes 30 February — a *known* month (02) and
     * *known* day (30) that is not a real calendar date; TI000/CBSS encode an
     * unknown day as `00`, never as an impossible day, so this is rejected, not
     * treated as "day unknown". `30010103321` (resolves only to
     * 2030) and `26123100119` (2026-12-31) are future dates -> future-birth-date rule.
     */
    public const INVALID_DATE = ['50023003334', '30010103321', '26123100119'];
}
