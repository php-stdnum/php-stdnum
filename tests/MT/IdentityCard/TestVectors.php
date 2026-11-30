<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\MT\IdentityCard;

/**
 * Maltese identity card number test corpus. No real personal-ID numbers (GDPR,
 * Privacy and disclosure) — every value is a format placeholder (`0000001A`, `9999999Z`) or
 * algorithm-constructed. python-stdnum has no module for this number, so there is
 * no differential oracle: the sourced format (EU TIN portal + OECD AEOI sheet,
 * verbatim agreement) is truth, the RO-CNP approach (docs/reference/mt.md#mt-identity-card-provenance). The number has no
 * check digit, so validation is exactly the shape, the 3–7 digit length and the
 * eight-letter set.
 */
final class TestVectors
{
    /**
     * Valid identity card numbers — one per allowed letter, proving the whole
     * set {A, B, G, H, L, M, P, Z} is accepted. All canonical (7 digits + letter).
     */
    public const VALID = [
        '0000001A',
        '0000002B',
        '0000003G',
        '0000004H',
        '0000005L',
        '1234567M',
        '0000007P',
        '9999999Z',
    ];

    /**
     * Accepted input forms that normalize to the canonical 7-digit + letter value:
     * [input, canonical]. The short form (up to four leading zeros omitted) is
     * left-padded to seven; the letter is upper-cased; whitespace/`-` are stripped.
     */
    public const NORMALIZES = [
        ['123M', '0000123M'],        // 3-digit short form (lower boundary) -> padded
        ['31287g', '0031287G'],      // 5 digits + lowercase letter -> padded + upper
        ['1234567m', '1234567M'],    // full-length lowercase letter
        ['0000123 M', '0000123M'],   // whitespace stripped
    ];

    /**
     * A trailing letter outside {A, B, G, H, L, M, P, Z} -> InvalidComponent.
     * `C` and `I` are real letters deliberately excluded — proving the set is not
     * over-accepted.
     */
    public const INVALID_COMPONENT = ['1234567X', '1234567C', '0000001I'];

    /** A digit count outside 3–7 -> InvalidLength (too short, too long). */
    public const INVALID_LENGTH = ['12M', '12345678M'];

    /**
     * A wrong shape -> InvalidFormat: no letter, a leading letter, two trailing
     * letters, and the empty string.
     */
    public const INVALID_FORMAT = ['?', '1234567', 'M1234567', '123456MM', ''];
}
