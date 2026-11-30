<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\SI\Emso;

/**
 * Slovenian EMŠO test corpus. No real personal-ID numbers (GDPR, Privacy and disclosure): each
 * valid row's check digit is the weighted mod-11 control computed by the
 * algorithm over a synthetic `DDMMYYY RR SSS`, cross-checked against
 * python-stdnum `si/emso`. `1001939010017` and `2001939010010` are the two worked
 * examples published by ZPIZ (*Modul 11*, Priloga 6) — the state authority that
 * documents the algorithm. All temporal rows are evaluated at the fixed
 * reference `now = 2026-06-15` (UTC).
 */
final class TestVectors
{
    /** Valid EMŠOs across the century split (three-digit year) and both sexes. */
    public const VALID = [
        '0101006500499',   // 2006-01-01 (YYY=006 -> 2000s), male
        '1506970501236',   // 1970-06-15 (YYY=970 -> 1900s), male
        '2003005506006',   // 2005-03-20 (YYY=005 -> 2000s), female (SSS=600)
        '1010850501008',   // 1850-10-10 (YYY=850 -> 1800s), male
        '2902004001231',   // 2004-02-29 (leap-year boundary)
        '1001939010017',   // ZPIZ Priloga 6 example A: Σ=114, 114 mod 11 = 4, K = 11-4 = 7
        '2001939010010',   // ZPIZ Priloga 6 example B: Σ=121, 121 mod 11 = 0, K = 0 (r=0 seam)
    ];

    /**
     * Accepted input forms that normalize to the canonical 13-digit value:
     * [input, canonical]. Only whitespace is a recognised separator.
     */
    public const NORMALIZES = [
        ['0101 0065 00499', '0101006500499'],
        ['1506970 501236', '1506970501236'],
    ];

    /**
     * Valid date, wrong weighted mod-11 check digit -> InvalidChecksum.
     * `0101990500020` is the remainder-1 seam (1990-01-01, Σ=89, 89 mod 11 = 1):
     * ZPIZ Priloga 6 says *"Če je ostanek pri delitvi enak '1', je številka
     * napačna"* — no such EMŠO is ever issued, so it must reject. The old
     * `(… mod 11) mod 10` mapping wrongly accepted it as K=0.
     */
    public const INVALID_CHECKSUM = ['1506970501235', '0101990500020'];

    /** Wrong length -> InvalidLength (short and long). */
    public const INVALID_LENGTH = ['150697050123', '15069705012366'];

    /** A non-digit value -> InvalidFormat. */
    public const INVALID_FORMAT = ['150697050123X'];

    /**
     * A non-calendar date -> InvalidDate. `3104006500499` is April 31 (no such
     * day); `2902190001238` is 1900-02-29 (1900 is not a leap year).
     */
    public const INVALID_DATE = ['3104006500499', '2902190001238'];
}
