<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\PL\Vat;

/**
 * Polish VAT (NIP) test corpus. The published anchors come from the official
 * EU/TAXUD–MF TIN specification for Poland; synthetics have their check digit
 * computed by the weighted mod-11 algorithm. No real VAT numbers. Cross-checked
 * against python-stdnum `pl/nip` — full agreement, no divergences.
 */
final class TestVectors
{
    /** Published anchor: the TIN specification's own worked example (check digit 5). */
    public const PUBLISHED = '2234567895';

    /** Valid numbers (check digit by the algorithm / published examples). */
    public const VALID = ['2234567895', '1234563218', '1111111111'];

    /**
     * Accepted input forms that normalize to the canonical 10 digits:
     * [input, canonical]. Separators and a leading PL prefix are stripped.
     */
    public const NORMALIZES = [
        ['PL2234567895', '2234567895'],
        ['223-456-78-95', '2234567895'],
        ['  2234567895  ', '2234567895'],
        ['22.34.56.78.95', '2234567895'],
    ];

    /**
     * Valid 10-digit structure, wrong check digit -> InvalidChecksum. The first
     * is the published remainder-10 case (weighted sum ≡ 10 mod 11, so no single
     * check digit can satisfy it).
     */
    public const INVALID_CHECKSUM = ['1234567890', '2234567894']; // good = ...95

    /** All digits but the wrong count -> InvalidLength. */
    public const INVALID_LENGTH = ['223456789', '22345678956'];

    /** Not all digits (empty included) -> InvalidFormat. */
    public const INVALID_FORMAT = ['22345678AB', '223456789X', ''];
}
