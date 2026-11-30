<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\DE;

/**
 * German VAT (USt-IdNr.) test corpus: algorithm-constructed synthetics, each
 * check digit computed by ISO 7064 Mod 11,10. No real VAT numbers, and no
 * copied anchors (the contribution guide). Cross-checked against
 * python-stdnum `de/vat`.
 */
final class TestVectors
{
    /** Primary synthetic anchor (check digit by ISO 7064 Mod 11,10). */
    public const PUBLISHED = '135792460';

    /** Synthetic valid numbers (check digit by the algorithm). */
    public const VALID = ['135792460', '123456788', '100000008'];

    /**
     * Accepted input forms that normalize to the canonical 9 digits:
     * [input, canonical]. Separators and a leading DE prefix are stripped.
     */
    public const NORMALIZES = [
        ['DE135792460', '135792460'],
        ['DE 135,792 460', '135792460'],
        ['135.792.460', '135792460'],
        ['  135-792-460  ', '135792460'],
    ];

    /**
     * Leading zero, valid Mod 11,10 checksum: WE accept (structure + checksum
     * only); the oracle rejects it as invalid_format (first digit 0). The leading-
     * digit rule is unsourced — the BZSt spec is "nine, digits only", stating such
     * rules for RO/BE but not DE — so we do not invent it (Vat and online verification); existence is
     * VIES's job. Deliberate, documented divergence.
     */
    public const LEADING_ZERO_DIVERGES = '000000003';

    /** Not all digits (empty included: no digits at all) -> InvalidFormat. */
    public const INVALID_FORMAT = ['89113245X', 'ABCDEFGHI', ''];

    /** All digits but the wrong count -> InvalidLength. */
    public const INVALID_LENGTH = ['89113245', '1357924600'];

    /** Valid 9-digit structure, wrong check digit -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['891132455', '123456789']; // good = ...456 / ...788
}
