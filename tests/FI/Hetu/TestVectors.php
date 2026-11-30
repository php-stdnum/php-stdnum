<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\FI\Hetu;

/**
 * Finnish henkilötunnus (HETU) test corpus. No real personal-ID numbers (GDPR,
 * Privacy and disclosure): each valid row's control character is the mod-31 check character
 * computed by the algorithm over the synthetic `DDMMYYiii`, cross-checked against
 * python-stdnum `fi/hetu`. `131052-308T` is DVV's own published example
 * (dvv.fi/en/personal-identity-code: «Anna Suomalainen’s personal identity code
 * is 131052-308T»); the rows derived from it keep its digits. All temporal rows are evaluated at the fixed reference
 * `now = 2026-06-15` (UTC).
 */
final class TestVectors
{
    /** Valid HETUs across the century markers (+ = 1800s, -/Y…U = 1900s, A…F = 2000s). */
    public const VALID = [
        '131052-308T',   // 1952-10-13 (marker -, 1900s)
        '010100A100N',   // 2000-01-01 (marker A, 2000s)
        '290200A002C',   // 2000-02-29 (leap)
        '150699+150W',   // 1899-06-15 (marker +, 1800s)
        '131052Y308T',   // 1952-10-13 (marker Y, an alternate 1900s marker)
    ];

    /**
     * Accepted input forms that normalize to the canonical 11-character value:
     * [input, canonical]. Whitespace is stripped and the string is upper-cased.
     */
    public const NORMALIZES = [
        ['131052-308t', '131052-308T'],   // lower-case control char -> upper (marker '-' keeps 1952)
        ['010100a100n', '010100A100N'],   // lower-case marker 'a' -> 'A' + control (2000-01-01, past)
        [' 131052-308T ', '131052-308T'], // surrounding whitespace
    ];

    /**
     * Format failures -> InvalidFormat: an out-of-range month (regex), an invalid
     * century marker, non-digit date, or a bad control character. The alphabet is
     * checked before length, including when both the alphabet and width are wrong.
     */
    public const INVALID_FORMAT = [
        '132052-308T',   // month 20
        '131052G308T',   // invalid century marker G
        'aa1052-308t',   // non-digit date
        '010200-002?',   // invalid control character
        '13?',           // forbidden character and a wrong length
    ];

    /**
     * Wrong length with the alphabet intact -> InvalidLength (Validation and typed failures): the missing
     * century marker leaves ten characters, no longer swallowed by the format regex.
     */
    public const INVALID_LENGTH = ['131052308T', '131052-308TX'];

    /** Valid structure/date, wrong mod-31 control character -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['131052-308U'];

    /**
     * Individual-number range failures -> InvalidComponent: below 002 (reserved),
     * or the temporary range 900-999 (rejected unless allowArtificial is set).
     */
    public const INVALID_COMPONENT = ['131052-001W', '131052-900W'];

    /**
     * A non-calendar date or a future birth date -> InvalidDate. `310200A002N`
     * (Feb 31, control otherwise correct) is not a calendar date; `010130A007D`
     * resolves to 2030-01-01, future relative to now = 2026-06-15.
     */
    public const INVALID_DATE = ['310200A002N', '010130A007D'];

    /** The temporary range 900-999 is accepted only when allowArtificial is set. */
    public const TEMPORARY = '131052-900W';
}
