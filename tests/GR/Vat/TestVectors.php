<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\GR\Vat;

/**
 * Greek VAT (ΑΦΜ) test corpus. `060000009` is an algorithm-constructed synthetic
 * anchor (VIES-unassigned); the other numbers have their powers-of-two
 * mod-11 check computed by the algorithm. No real VAT numbers. Cross-checked
 * against python-stdnum `gr/vat` with zero divergences on validity and reason
 * (GR VAT (ΑΦΜ)).
 */
final class TestVectors
{
    /** Algorithm-constructed synthetic anchor (`EL 060000009`). */
    public const PUBLISHED = '060000009';

    /** Valid numbers (check by the powers-of-two mod-11 algorithm). */
    public const VALID = ['060000009', '123456783', '040000006', '999999993'];

    /**
     * Accepted input forms that normalize to the canonical nine digits: [input,
     * canonical]. Separators, whitespace, the `EL`/`GR` prefix and the legacy
     * eight-digit form (left-zero-padded) are handled.
     */
    public const NORMALIZES = [
        ['EL060000009', '060000009'],
        ['GR 060000009', '060000009'],
        ['60000009', '060000009'],
        ['060000009', '060000009'],
    ];

    /** Valid structure, fails the mod-11 check -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['123456781', '024959200'];

    /** All digits but the wrong count -> InvalidLength. */
    public const INVALID_LENGTH = ['0600000090', '1234567'];

    /** Not all digits (empty included) -> InvalidFormat. */
    public const INVALID_FORMAT = ['12345678X', ''];
}
