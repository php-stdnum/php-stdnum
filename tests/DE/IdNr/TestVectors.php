<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\DE\IdNr;

/**
 * German Steuerliche Identifikationsnummer (IdNr) test corpus. No real
 * personal-ID numbers (GDPR, Privacy and disclosure): each valid row's 11th digit is the
 * ISO/IEC 7064 MOD 11,10 check digit computed by the algorithm over a
 * synthetic first-ten whose digit frequencies satisfy the structural rule,
 * cross-checked against python-stdnum `de/idnr`. `65929970489`,
 * `57549285017` and `25768131411` are the worked examples of Table 2-1 of ELSTER's
 * "Prüfung der Steuer- und Steueridentifikationsnummer" (Bayerisches Landesamt für
 * Steuern), which takes them «laut Konzept des ITZ BUND» and forbids their use in
 * submissions to ELSTER (tests/Oracle/fixtures/README.md).
 */
final class TestVectors
{
    /** Valid IdNrs: the first ten digits have exactly one digit repeated (2 or 3 times). */
    public const VALID = [
        '11234567890',   // '1' appears twice
        '72148693092',   // '9' twice (non-adjacent)
        '56192837462',   // '6' twice
        '65929970489',   // ELSTER Table 2-1: '9' three times, NON-consecutive (positions 3,5,6) -> allowed
        '57549285017',   // ELSTER Table 2-1: '5' three times, non-consecutive -> allowed
        '25768131411',   // ELSTER Table 2-1: '1' three times, non-consecutive -> allowed
    ];

    /** Valid structure, wrong MOD 11,10 check digit -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['72148693029'];

    /**
     * Structural failures -> InvalidFormat: no digit repeats in the first ten
     * (all distinct), more than one digit repeats, three identical digits at
     * directly consecutive positions (a `ddd` run — forbidden by BZSt even
     * though the frequency rule alone would allow it), a leading zero, or a
     * non-digit.
     */
    public const INVALID_FORMAT = [
        '12345678903',   // first ten all distinct -> no repeated digit
        '22334455668',   // several digits repeat -> not "exactly one"
        '72748693095',   // more digits repeated ('7' and '9')
        '11123456786',   // '111' run: a tripled digit at three consecutive positions
        '12345556788',   // '555' run: a tripled digit at three consecutive positions
        '02476291358',   // leading zero
        '1234567890X',   // non-digit
    ];

    /** Wrong length -> InvalidLength. */
    public const INVALID_LENGTH = ['1234567890', '361234567890'];
}
