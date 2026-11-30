<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\BG\Egn;

/**
 * Bulgarian ЕГН (EGN) test corpus. No real personal-ID numbers (GDPR, Privacy and disclosure):
 * each valid row's check digit is the weighted mod-11-mod-10 control computed by
 * the algorithm over a synthetic `YYMMDD` + serial, cross-checked against
 * python-stdnum `bg/egn`. All temporal rows are evaluated at the fixed reference
 * `now = 2026-06-15` (UTC).
 */
final class TestVectors
{
    /** Valid EGNs across the month-offset century encodings. */
    public const VALID = [
        '8032050938',   // 1880-12-05 (month 32 -> 19th century, month 12)
        '7523160944',   // 1875-03-16 (month 23 -> 19th century, month 03)
        '5409102007',   // 1954-09-10 (20th century)
        '0001015005',   // 1900-01-01 (20th century)
    ];

    /**
     * Accepted input forms that normalize to the canonical 10-digit value:
     * [input, canonical]. Whitespace, `.` and `-` are stripped.
     */
    public const NORMALIZES = [
        ['752316 094 4', '7523160944'],
        ['80.32.05.09.38', '8032050938'],
    ];

    /** Valid date, wrong weighted mod-11 check digit -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['8032050937'];

    /** Wrong length -> InvalidLength (short and long). */
    public const INVALID_LENGTH = ['803205093', '80320509381'];

    /** A non-digit value -> InvalidFormat. */
    public const INVALID_FORMAT = ['7552A19532'];

    /**
     * A non-calendar date or a future birth date -> InvalidDate. `8019013178`
     * (month 19) is not a calendar date; `7542015571` resolves to 2075-02-01
     * (month 42 -> 21st century), future relative to now = 2026-06-15.
     */
    public const INVALID_DATE = ['8019013178', '7542015571'];
}
