<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\NL\Vat;

/**
 * Dutch VAT (btw-identificatienummer) test corpus. The anchor is the government's
 * own worked example (`000099998B57`, ISO 7064 Mod 97,10); every other value is
 * algorithm-constructed, its check computed by one of the two algorithms
 * (`001216120B01` old form, `097637951B41` new form, the sequential
 * `123456789B90` negative). No real VAT numbers. Cross-checked against python-stdnum
 * `nl/btw` — agreement on validity and reason for every row here; the two
 * documented posture divergences live in the oracle corpus (NL VAT (btw-id)).
 */
final class TestVectors
{
    /** Government worked example — valid via ISO 7064 Mod 97,10. */
    public const PUBLISHED = '000099998B57';

    /** Valid numbers spanning both accepted checks (mod-97 and elfproof). */
    public const VALID = ['000099998B57', '097637951B41', '123456789B13', '001216120B01'];

    /**
     * Old RSIN/BSN-derived numbers valid via the Dutch 11-test (elfproof) but
     * NOT via Mod 97,10 — proving the elfproof path is load-bearing.
     */
    public const VALID_ELFPROOF_ONLY = ['001216120B01'];

    /**
     * Numbers valid via ISO 7064 Mod 97,10 over `NL`+number but NOT via the
     * elfproof (their identifier is not a valid BSN) — proving the mod-97 path
     * is load-bearing.
     */
    public const VALID_MOD97_ONLY = ['000099998B57', '097637951B41', '123456789B13'];

    /**
     * Accepted input forms that normalize to the canonical 12-character value:
     * [input, canonical]. Separators, surrounding whitespace, a leading `NL`
     * prefix and lower case are all stripped/upcased.
     */
    public const NORMALIZES = [
        ['NL000099998B57', '000099998B57'],
        ['nl000099998b57', '000099998B57'],
        ['001216120-B-01', '001216120B01'],
        ['  001216120B01  ', '001216120B01'],
        ['001.216.120.b.01', '001216120B01'],
    ];

    /** Valid 12-char structure, fails BOTH the 11-test and Mod 97,10 -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['123456789B90', '999999999B01', '808110350B01'];

    /** Right shape, wrong length -> InvalidLength (short and long). */
    public const INVALID_LENGTH = ['123456789B1', '00099998B57', '123456789B130', '123456789B1300'];

    /** Wrong character class / missing or misplaced `B` (empty included) -> InvalidFormat. */
    public const INVALID_FORMAT = ['?', '12345678AB13', '123456789013', '123456789B1X', '1234567890B1', ''];
}
