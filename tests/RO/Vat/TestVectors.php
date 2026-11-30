<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\RO\Vat;

/**
 * Romanian VAT (CIF/CUI) test corpus. The anchor `11111110` is an
 * algorithm-constructed synthetic that exercises the `10 → 0` rule (raw remainder
 * 10, check digit 0; RO VAT (CIF/CUI)); the other company numbers have their check digit
 * computed by the weighted algorithm across lengths 2-10. A CIF/CUI is 2-10
 * digits — a 13-digit CNP is a personal identifier, NOT a VAT number, and is
 * rejected here (a documented, deliberate divergence from python-stdnum's `ro/cf`
 * hybrid; RO VAT (CIF/CUI)). No real VAT numbers.
 */
final class TestVectors
{
    /** Algorithm-constructed anchor: an 8-digit CIF/CUI whose raw remainder is 10 (check digit 0). */
    public const PUBLISHED = '11111110';

    /** Valid company numbers (check digit by the algorithm) across lengths 2-10. */
    public const VALID_CUI = ['19', '4916', '888880', '11111110', '135481468', '2999999980'];

    /** Every valid form, for the top-level acceptance test. */
    public const VALID = ['19', '4916', '888880', '11111110', '135481468', '2999999980'];

    /**
     * Accepted input forms that normalize to the canonical digits: [input,
     * canonical]. Separators, whitespace, a leading `RO` prefix and lower case
     * are all stripped/upcased.
     */
    public const NORMALIZES = [
        ['RO11111110', '11111110'],
        ['RO 111 111 10', '11111110'],
        ['ro-11111110', '11111110'],
    ];

    /** Valid structure, wrong check digit -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['11111111', '135481469'];

    /**
     * A digit string whose length is not 2-10 -> InvalidLength (a 13-digit CNP
     * included: a CNP is not a VAT number). Empty moved to InvalidFormat under the
     * canonical guard order (Validation and typed failures).
     */
    public const INVALID_LENGTH = ['1', '12345678901', '1630615127181'];

    /**
     * Non-digit, an in-range leading zero, or empty (nothing to classify) ->
     * InvalidFormat. The character class is checked before length (Validation and typed failures), so
     * `''` is InvalidFormat, not InvalidLength.
     */
    public const INVALID_FORMAT = ['O123', 'ABC', '0185472', ''];
}
