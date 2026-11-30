<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\EE\Isikukood;

/**
 * Estonian isikukood (IK) test corpus. No real personal-ID numbers (GDPR,
 * Privacy and disclosure). The legacy VALID rows were cross-checked against python-stdnum
 * `ee/ik`; CHECKSUM has its own independently calculated expectations below.
 * All temporal rows use the fixed reference `now = 2026-06-15` (UTC).
 */
final class TestVectors
{
    /**
     * Independently constructed synthetic bodies and decimal controls.
     *
     * Arithmetic reference: DG TAXUD, Functional Specifications – TIN Algorithms,
     * v7.00 (22 November 2024), Table 14 (Estonia), CORROBORATED in docs/reference/ee.md#ee-isikukood-provenance:
     * https://taxation-customs.ec.europa.eu/document/download/d416448b-e055-472d-b0e0-4ffc07a7a407_en
     *
     * S1/S2 are independently calculated positional sums before modulo 11. Every
     * ordinary first residue and every second residue has an anchor; the second
     * pass is selected only when S1 mod 11 is 10. The two sums are expanded over
     * fresh synthetic bodies, not obtained from the production checksum helper.
     * This pins corroborated arithmetic and the existing parser domain, not EVS
     * formation, serial allocation, real identities or reserved test numbers.
     *
     * @var array<string, array{string, int}>
     */
    public const CHECKSUM = [
        'first-pass-residue-0' => ['3991231116', 0], // S1=110, S2=164
        'first-pass-residue-1' => ['3991231117', 1], // S1=111, S2=167
        'first-pass-residue-2' => ['3991231118', 2], // S1=112, S2=170
        'first-pass-residue-3' => ['3991231119', 3], // S1=113, S2=173
        'first-pass-residue-4' => ['3991231121', 4], // S1=114, S2=151
        'first-pass-residue-5' => ['3991231122', 5], // S1=115, S2=154
        'first-pass-residue-6' => ['3991231111', 6], // S1=105, S2=149
        'first-pass-residue-7' => ['3991231112', 7], // S1=106, S2=152
        'first-pass-residue-8' => ['3991231113', 8], // S1=107, S2=155
        'first-pass-residue-9' => ['3991231114', 9], // S1=108, S2=158
        'second-pass-residue-0' => ['3991231176', 0], // S1=164, S2=176
        'second-pass-residue-1' => ['3991231139', 1], // S1=131, S2=177
        'second-pass-residue-2' => ['3991231267', 2], // S1=164, S2=178
        'second-pass-residue-3' => ['3991231164', 3], // S1=153, S2=168
        'second-pass-residue-4' => ['3991231127', 4], // S1=120, S2=169
        'second-pass-residue-5' => ['3991231255', 5], // S1=153, S2=170
        'second-pass-residue-6' => ['3991231152', 6], // S1=142, S2=160
        'second-pass-residue-7' => ['3991231115', 7], // S1=109, S2=161
        'second-pass-residue-8' => ['3991231188', 8], // S1=175, S2=184
        'second-pass-residue-9' => ['3991231371', 9], // S1=175, S2=163
        'second-pass-residue-10' => ['3991231279', 0], // S1=175, S2=186
        '1804-leap-male' => ['1040229001', 0], // S1=99, S2=137
        '1885-female' => ['2851231999', 3], // S1=234, S2=170
        '1900-nonleap' => ['3000228001', 5], // S1=82, S2=114
        '1996-leap-female' => ['4960229001', 5], // S1=126, S2=192
        '2000-leap' => ['5000229001', 3], // S1=91, S2=129
        'reference-day-female' => ['6260615001', 1], // S1=100, S2=154
        'current-parser-serial-000' => ['5000229000', 2], // S1=90, S2=126
        'current-parser-serial-710' => ['5000229710', 1], // S1=155, S2=135
        'current-parser-serial-711' => ['5000229711', 2], // S1=156, S2=138
        'current-parser-serial-999' => ['5000229999', 4], // S1=252, S2=180
    ];

    /** Valid isikukoodid across the century encodings (leading digit 1-6; all past). */
    public const VALID = [
        '36805287350',   // 1968-05-28, male (leading 3 -> 1900s)
        '18512310016',   // 1885-12-31, male (leading 1 -> 1800s)
        '46805287351',   // 1968-05-28, female (leading 4 -> 1900s)
        '50506150025',   // 2005-06-15, male (leading 5 -> 2000s)
    ];

    /**
     * Accepted input forms that normalize to the canonical 11-digit value:
     * [input, canonical]. Whitespace is tolerated by this parser; dots and
     * dashes are not stripped. This input tolerance is not an issuer rule.
     */
    public const NORMALIZES = [
        ['368 052 87350', '36805287350'],
        ['5050615 0025', '50506150025'],
    ];

    /** Valid date, wrong two-pass mod-11 check digit -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['36805287359'];

    /** Wrong length -> InvalidLength (short and long). */
    public const INVALID_LENGTH = ['3680528735', '368052873500'];

    /** A non-digit value -> InvalidFormat. */
    public const INVALID_FORMAT = ['3680528735X'];

    /**
     * A leading digit outside 1-6 -> InvalidComponent. The regulation in force
     * (RT I, 19.11.2025, 3, § 4) gives the first digit meanings 1-6 only, so `0`,
     * `7`, `8` and `9` name no century. `70001010008` and `80001010009` carry a
     * correct check digit, so only the first digit rejects them.
     */
    public const INVALID_COMPONENT = ['00001010004', '90001010000', '70001010008', '80001010009'];

    /**
     * A non-calendar date -> InvalidDate. `34002300007` is 1940-02-30.
     */
    public const INVALID_DATE = ['34002300007'];
}
