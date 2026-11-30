<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\SK\Rc;

/**
 * Slovak rodné číslo (RČ) test corpus — derived from **Act No. 301/1995 Coll. §2**
 * primary text, not from the implementation and NOT assumed identical to the
 * Czech scheme. No real personal-ID numbers (GDPR, Privacy and disclosure): each
 * 10-digit row's whole value is divisible by 11 (§2(5) — no mod-10 exception).
 * Temporal rows are evaluated at `now = 2026-06-15` (UTC).
 *
 * Deliberate divergences from Czech policy, sourced from the statute:
 *  - the month carries +50 for women and NOTHING else — Slovakia has no Czech
 *    `+20` band, so `0421010007` (month 21) and `0471010023` (month 71) are
 *    INVALID here though VALID in the Czech corpus; and
 *  - §2 is silent on a `000` serial, so `535101000` is VALID here (Vat and online verification) though
 *    the Czech ČSSZ rule (test 4) rejects it.
 */
final class TestVectors
{
    /** Valid RČ: 10-digit (male, female +50, 2000s, 1954 seam), 9-digit (18YY, 1953), and the 000-serial. */
    public const VALID = [
        '7103194175',   // 1971-03-19 male (10-digit)
        '7153192750',   // 1971-03-19 female (+50)
        '0506191235',   // 2005-06-19 (10-digit)
        '5401010010',   // 1954-01-01 (10-digit seam)
        '991231581',    // 1899-12-31 (9-digit)
        '590312038',    // 1859-03-12 (9-digit, YY=59 -> 1859)
        '545101123',    // 1854-01-01 female (9-digit, 18YY)
        '530101123',    // 1953-01-01 (9-digit seam)
        '535101000',    // 1953-01-01 female, serial 000 — VALID in SK (CZ rejects it)
    ];

    /**
     * Accepted input forms that normalize to the canonical digit value:
     * [input, canonical]. A `/` separator and whitespace are stripped.
     */
    public const NORMALIZES = [
        ['710319/4175', '7103194175'],
        ['710319 4175', '7103194175'],
    ];

    /** Whole value not divisible by 11 -> InvalidChecksum (incl. the old mod-10 exception `8501010090`). */
    public const INVALID_CHECKSUM = ['7103194176', '8501010090'];

    /** Wrong length -> InvalidLength (8 or 11 digits). */
    public const INVALID_LENGTH = ['71031941', '71031941755'];

    /** A non-digit value -> InvalidFormat. */
    public const INVALID_FORMAT = ['710319417X'];

    /**
     * Impossible/future dates -> InvalidDate. `1103494097` = day 49; `0041010002`
     * = month 41; `0421010007` (month 21) and `0471010023` (month 71) are the
     * Czech +20 bands Slovakia does NOT authorise (they decode to month 21, not a
     * real month); `3006191232` = 2030; `5301010000` = 2053.
     */
    public const INVALID_DATE = ['1103494097', '0041010002', '0421010007', '0471010023', '3006191232', '5301010000'];
}
