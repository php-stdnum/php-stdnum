<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\IE\Vat;

/**
 * Irish VAT test corpus.
 *
 * Published, checksum-valid anchors, now from three authorities (Irish VAT suffixes):
 *  - OECD Ireland TIN sheet: `1234567T`, `1497955KA`;
 *  - Revenue ROS VIES schema notes (`viesnot.pdf`), the field whose row reads
 *    "The VAT registered number of the Trader": `1234567T` ("Existing Format")
 *    and `1234567FA` ("New Format");
 *  - DG TAXUD FS-TIN v7.00 Table 21, five worked samples that also publish the
 *    arithmetic itself: `1234567T`, `1234567TW`, `1234577W`, `1234577WW`,
 *    `1234577IA`.
 *
 * All of them reproduce here, which is what upgraded the mod-23 check letter and
 * the `{A…I, W}` trailing contributions from oracle-corroborated to SOURCED.
 *
 * TWO ALPHABETS (Irish VAT suffixes). The check position is `[A-W]`; the optional suffix is
 * Revenue's `[A-ITWXZ]`. They are different sets, and `Y` is in neither. A suffix
 * of `T`, `X` or `Z` has no published numeric contribution, so such a value is
 * accepted on structure with no check letter computed — see SUFFIX_UNCHECKED.
 *
 * The remaining numbers are algorithm-constructed. No real VAT numbers. Cross-checked against
 * python-stdnum `ie/vat`; deliberate divergences — the 9-character old-style
 * "chimera" we reject and it accepts, and the whole suffix alphabet.
 */
final class TestVectors
{
    /** OECD official example — new system, seven digits + one check letter. */
    public const PUBLISHED_NEW = '1234567T';

    /** OECD official example — new system, seven digits + check letter + trailing letter. */
    public const PUBLISHED_NEW_TWO_LETTER = '1497955KA';

    /** Revenue's own "New Format" sample for the Tradernumber field. */
    public const PUBLISHED_REVENUE_NEW_FORMAT = '1234567FA';

    /**
     * Valid numbers across both systems (new 8/9-char and old-style), including
     * every published anchor from the three authorities named above.
     */
    public const VALID = [
        '1234567T', '1497955KA', '6238994G', '6238994PA', '4F00451E', '3628739UA',
        '1234567FA', '1234567TW', '1234577W', '1234577WW', '1234577IA',
    ];

    /**
     * Suffixes Revenue publishes whose numeric contribution NOBODY publishes, so
     * the check letter is not computable and the value is accepted on structure
     * alone [UNSOURCED:ie-vat-suffix-contribution].
     */
    public const SUFFIX_UNCHECKED = ['1234567TX', '1234567FX', '6238994GX', '6238994GZ', '1234567AZ', '1234567PT'];

    /**
     * Old-style numbers with a `+`/`*` symbol in second position. The symbols are
     * library-corroborated but primary-unsourced, so they are accepted
     * permissively rather than rejected (IE VAT). Algorithm-constructed.
     */
    public const VALID_SYMBOL_POS2 = ['0+00000W', '1+00000B'];

    /**
     * Accepted input forms that normalize to the canonical value: [input,
     * canonical]. Separators, whitespace, case and a leading `IE` prefix handled.
     */
    public const NORMALIZES = [
        ['IE1234567T', '1234567T'],
        ['IE 1234567 T', '1234567T'],
        ['ie6238994g', '6238994G'],
        ['1234567T', '1234567T'],
    ];

    /** Valid structure, the check letter fails its mod-23 calculation -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['6238994F', '1234567A', '1Z23456A', '1234567GA'];

    /** Well-formed positions but the wrong overall length -> InvalidLength. */
    public const INVALID_LENGTH = ['123456', '1234567ABC'];

    /**
     * Not a recognizable IE structure: a symbol in a digit position, seven digits
     * and a non-letter check position, an out-of-alphabet suffix, or an empty
     * string -> InvalidFormat. The `4F00451E…` rows are the old-style "chimera":
     * a valid 8-char old-style number with an extra trailing letter, so a
     * 9-char value in the old system — which has no 9-char form (Revenue VIES
     * Traders Manual §4.8: old style is "six digits and two letters"). The old
     * branch never validated position 9, so these were false positives.
     *
     * `1234567TX` was here until Irish VAT suffixes and was WRONG: Revenue publishes X in the
     * suffix. It now lives in SUFFIX_UNCHECKED. `12345678` stays for now, but for
     * a reason that no longer holds cleanly — Revenue's expression begins
     * `[0-9]{7,8}` and so permits an eight-digit body. The eight-digit body remains a separate scope question.
     */
    public const INVALID_FORMAT = ['4?00451F', '123Q567T', '4F0045XE', '12345678', '', '4F00451EA', '4F00451EW', '4F00451EB'];

    /**
     * In the CHECK position (the eight-character form) X/Y/Z are impossible — the
     * mod-23 output alphabet cannot produce them — and `Y` is out of the suffix
     * alphabet in the nine-character form too, on two independent authorities.
     * Kept adjacent to SUFFIX_UNCHECKED so the two alphabets are never re-merged.
     */
    public const INVALID_FORMAT_CHECK_POSITION = ['1234567X', '1234567Y', '1234567Z'];

    /** Suffixes outside Revenue's published `[A-ITWXZ]` -> InvalidFormat (Irish VAT suffixes). */
    public const INVALID_FORMAT_SUFFIX = ['1234567FY', '1234567RJ', '1234567DK', '1234567KV', '1234567GS'];
}
