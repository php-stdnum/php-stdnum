<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\LT\AsmensKodas;

/**
 * Lithuanian asmens kodas (AK) test corpus. No real personal-ID numbers (GDPR,
 * Privacy and disclosure): each valid row's check digit is the two-pass weighted mod-11 control
 * computed by the algorithm (the same scheme as EE, {@see \Stdnum\Support\EstonianLithuanianCode}),
 * cross-checked against python-stdnum `lt/asmens`. `33309240064` is the OECD
 * Lithuania TIN sheet's own sample (Section I: «In Lithuania the TIN equals the
 * Lithuanian personal code»; Section II, natural persons: «Syntax: Sample
 * 33309240064»). All temporal rows are evaluated at the fixed reference
 * `now = 2026-06-15` (UTC).
 */
final class TestVectors
{
    /**
     * Valid asmens kodai — all leading `1`-`8`, so each names a century and
     * carries a resolvable birth date (a `9`-led ILTU code is not an
     * asmens kodas and is rejected, see {@see self::INVALID_COMPONENT}).
     */
    public const VALID = [
        '33309240064',   // 1933-09-24, male (leading 3 -> 1900s)
        '36805287350',   // 1968-05-28, male (identical scheme to EE isikukood)
        '50506150025',   // 2005-06-15, male (leading 5 -> 2000s)
        '18501010011',   // 1885-01-01, male (leading 1 -> 1800s, the lowest first digit)
        '61001010020',   // 2010-01-01, female (leading 6 -> 2000s, the highest first digit; check digit 0)
        '37501010033',   // 1975-01-01, male (a second digit above 6)
        '48001010010',   // 1980-01-01, female (check digit 0)
    ];

    /**
     * Accepted input forms that normalize to the canonical 11-digit value:
     * [input, canonical]. Only whitespace is a recognised separator.
     */
    public const NORMALIZES = [
        ['333 092 40064', '33309240064'],
    ];

    /**
     * Wrong two-pass mod-11 check digit -> InvalidChecksum. `33309240061` is the
     * OECD sample with its check digit 4 -> 1.
     */
    public const INVALID_CHECKSUM = ['33309240061'];

    /** Wrong length -> InvalidLength (short and long). */
    public const INVALID_LENGTH = ['3330924006', '333092400644'];

    /** A non-digit value -> InvalidFormat. */
    public const INVALID_FORMAT = ['3330924006X'];

    /**
     * A leading digit outside `1`-`8` -> InvalidComponent: `0` names no century;
     * `9` is the separately-defined ILTU foreigner code, not an asmens kodas
     * (docs/reference/lt.md#lt-asmens-kodas-provenance). `90001010001` (a `9`-led value whose EE-style check digit
     * would otherwise fail) confirms the domain check runs before the checksum.
     */
    public const INVALID_COMPONENT = ['00001010004', '90001010000', '90001010001'];

    /**
     * A non-calendar date or a future birth date -> InvalidDate. `34002300007` is
     * 1940-02-30 (not a calendar date); `70001010008` resolves to 2100-01-01 (a
     * leading 7 is read as the 2100s, with incomplete issuer evidence), future relative to now.
     */
    public const INVALID_DATE = ['34002300007', '70001010008'];
}
