<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\LU\Vat;

/**
 * Luxembourg VAT (n° TVA) test corpus. `70000015` is an algorithm-constructed
 * synthetic anchor (VIES-unassigned; 700000 mod 89 = 15), computed by
 * this library's own mod-89 check. The rest are algorithm-constructed. No real VAT
 * numbers.
 *
 * Cross-checked against python-stdnum `lu/tva` — zero divergences (LU VAT).
 */
final class TestVectors
{
    /** Algorithm-constructed synthetic anchor (700000 mod 89 = 15). */
    public const PUBLISHED = '70000015';

    /** Valid on both php-stdnum and python-stdnum (anchor + algorithm-constructed synthetics). */
    public const VALID = ['70000015', '10000053', '12345613', '20027424'];

    /**
     * Accepted input forms that normalize to the canonical digits: [input,
     * canonical]. Separators, whitespace and a leading `LU` prefix are handled.
     */
    public const NORMALIZES = [
        ['LU 700 000 15', '70000015'],
        ['LU70000015', '70000015'],
        ['lu-70000015', '70000015'],
        ['70000015', '70000015'],
    ];

    /** Wrong mod-89 check digits -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['30240291', '10000054'];

    /** Not eight digits -> InvalidLength. */
    public const INVALID_LENGTH = ['3024029', '700000150'];

    /** Not all digits (empty included) -> InvalidFormat. */
    public const INVALID_FORMAT = ['3024029A', ''];
}
