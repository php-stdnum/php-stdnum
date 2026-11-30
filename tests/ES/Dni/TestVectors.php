<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\ES\Dni;

/**
 * Spanish DNI / NIE test corpus. No real personal-ID numbers (GDPR, Privacy and disclosure):
 * every check letter is the mod-23 control computed by the algorithm over a
 * machine-chosen digit body, and cross-checked against python-stdnum `es/dni`
 * and `es/nie` (agreement on validity and reason for every row here).
 */
final class TestVectors
{
    /** Valid DNI (8 digits + mod-23 check letter) and NIE (X/Y/Z + 7 digits + letter). */
    public const VALID = [
        '12345678Z',   // DNI
        '00000000T',   // DNI, all-zero body -> T
        '53668586H',   // DNI, algorithm-constructed
        '99999999R',   // DNI
        'X2592751F',   // NIE, algorithm-constructed (X -> 0)
        'Y1234567X',   // NIE (Y -> 1)
        'Z0000000M',   // NIE (Z -> 2)
    ];

    /** Only DNI forms (digit-led) — the Person facet's resident case. */
    public const VALID_DNI = ['12345678Z', '00000000T', '53668586H', '99999999R'];

    /** Only NIE forms (X/Y/Z-led) — the foreigner case. */
    public const VALID_NIE = ['X2592751F', 'Y1234567X', 'Z0000000M'];

    /**
     * Accepted input forms that normalize to the canonical 9-character value:
     * [input, canonical]. Whitespace and dashes are stripped, letters upper-cased.
     */
    public const NORMALIZES = [
        ['12345678-Z', '12345678Z'],
        ['12345678 z', '12345678Z'],
        ['  12345678Z ', '12345678Z'],
        ['x-2592751-f', 'X2592751F'],
    ];

    /** Right shape, wrong control letter (or a trailing digit) -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['12345678A', 'X2592751A', '123456789', 'Z0000000A'];

    /** Right character classes, wrong length -> InvalidLength (short and long). */
    public const INVALID_LENGTH = ['1234567Z', 'X259275F', '123456789Z', 'X25927510F'];

    /**
     * Wrong character class: a non-digit/non-XYZ leading character (incl. the
     * K/L/M special NIFs, which are ES\Vat's job, not a DNI/NIE), a non-digit in
     * the body, or empty -> InvalidFormat.
     */
    public const INVALID_FORMAT = ['K2345678Z', 'Q2345678Z', '1A345678Z', 'X23456A7W', ''];
}
