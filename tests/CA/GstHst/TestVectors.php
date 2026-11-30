<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\CA\GstHst;

use Stdnum\GenericInvalidReason;

/**
 * Source-first complete GST/HST FORMAT examples, frozen before production.
 * The CRA program-account page illustrates 123456789 RT 0001. Other strings
 * are lexical constructions, not issuance, status, allocation or holder evidence.
 * No checksum or reference-allocation inference enters these expectations.
 */
final class TestVectors
{
    /** Input, canonical text, separated text, mask. All digits remain strings. */
    public const VALID = [
        'CRA ordinary account format illustration' => ['123456789RT0001', '123456789RT0001', '123456789 RT 0001', '1********RT***1'],
        'CRA printed account format illustration' => ['123456789 RT 0001', '123456789RT0001', '123456789 RT 0001', '1********RT***1'],
        'simplified-format construction' => ['123456789RT9999', '123456789RT9999', '123456789 RT 9999', '1********RT***9'],
        'simplified printed construction' => ['123456789 RT 9999', '123456789RT9999', '123456789 RT 9999', '1********RT***9'],
        'leading BN zero' => ['012345678RT0001', '012345678RT0001', '012345678 RT 0001', '0********RT***1'],
        'all-zero lexical endpoint' => ['000000000RT0000', '000000000RT0000', '000000000 RT 0000', '0********RT***0'],
        'all-nine lexical endpoint' => ['999999999RT9999', '999999999RT9999', '999999999 RT 9999', '9********RT***9'],
        'unrestricted reference construction' => ['123456789RT0042', '123456789RT0042', '123456789 RT 0042', '1********RT***2'],
        'zero reference construction' => ['123456789RT0000', '123456789RT0000', '123456789 RT 0000', '1********RT***0'],
        'interior BN zeros and reference zeros' => ['100000009RT0100', '100000009RT0100', '100000009 RT 0100', '1********RT***0'],
        'lowercase intact RT' => ['012345678rt0001', '012345678RT0001', '012345678 RT 0001', '0********RT***1'],
        'mixed intact Rt' => ['012345678 Rt 0001', '012345678RT0001', '012345678 RT 0001', '0********RT***1'],
        'mixed intact rT' => ['012345678 rT 0001', '012345678RT0001', '012345678 RT 0001', '0********RT***1'],
        'outer ASCII whitespace compact' => [" \t\n\r\v\f012345678rt0001\f\v\r\n\t ", '012345678RT0001', '012345678 RT 0001', '0********RT***1'],
        'outer ASCII whitespace separated' => [" \t\n\r\v\f012345678 RT 0001\f\v\r\n\t ", '012345678RT0001', '012345678 RT 0001', '0********RT***1'],
    ];

    /**
     * Original-byte bound precedes format. Incomplete/malformed envelopes are
     * InvalidFormat; only complete decimal RT envelopes reach numeric widths.
     */
    public const INVALID = [
        'empty' => ['', GenericInvalidReason::InvalidFormat],
        'ASCII whitespace only' => [" \t\n\r\v\f", GenericInvalidReason::InvalidFormat],
        'bare BN9' => ['123456789', GenericInvalidReason::InvalidFormat],
        'payroll program' => ['123456789RP0001', GenericInvalidReason::InvalidFormat],
        'corporate tax program' => ['123456789RC0001', GenericInvalidReason::InvalidFormat],
        'charity program' => ['123456789RR0001', GenericInvalidReason::InvalidFormat],
        'information program' => ['123456789RZ0001', GenericInvalidReason::InvalidFormat],
        'import program' => ['123456789RM0001', GenericInvalidReason::InvalidFormat],
        'wrong two-letter program' => ['123456789TT0001', GenericInvalidReason::InvalidFormat],
        'partial program' => ['123456789R0001', GenericInvalidReason::InvalidFormat],
        'missing program' => ['1234567890001', GenericInvalidReason::InvalidFormat],
        'wrong program and width' => ['12345678RP001', GenericInvalidReason::InvalidFormat],
        'missing BN' => ['RT0001', GenericInvalidReason::InvalidFormat],
        'missing reference' => ['123456789RT', GenericInvalidReason::InvalidFormat],
        'missing both numeric groups' => ['RT', GenericInvalidReason::InvalidFormat],
        'spaced missing BN' => ['RT 0001', GenericInvalidReason::InvalidFormat],
        'spaced missing reference' => ['123456789 RT', GenericInvalidReason::InvalidFormat],
        'three reference digits' => ['123456789RT000', GenericInvalidReason::InvalidLength],
        'five reference digits' => ['123456789RT00001', GenericInvalidReason::InvalidLength],
        'one reference digit' => ['123456789RT1', GenericInvalidReason::InvalidLength],
        'eight BN digits' => ['12345678RT0001', GenericInvalidReason::InvalidLength],
        'ten BN digits' => ['1234567890RT0001', GenericInvalidReason::InvalidLength],
        'one BN digit' => ['0RT0001', GenericInvalidReason::InvalidLength],
        'both numeric widths wrong' => ['12345678RT001', GenericInvalidReason::InvalidLength],
        'separated reference width' => ['123456789 RT 000', GenericInvalidReason::InvalidLength],
        'separated BN width' => ['12345678 RT 0001', GenericInvalidReason::InvalidLength],
        'leading reference zeros omitted' => ['123456789 RT 1', GenericInvalidReason::InvalidLength],
        'letter reference' => ['123456789RTABCD', GenericInvalidReason::InvalidFormat],
        'mixed reference' => ['123456789RT00A1', GenericInvalidReason::InvalidFormat],
        'letter BN' => ['12345A789RT0001', GenericInvalidReason::InvalidFormat],
        'numeric width and bad reference' => ['12345678RT00A', GenericInvalidReason::InvalidFormat],
        'country prefix' => ['CA123456789RT0001', GenericInvalidReason::InvalidFormat],
        'country prefix separated' => ['CA 123456789 RT 0001', GenericInvalidReason::InvalidFormat],
        'suffix-only account' => ['RT9999', GenericInvalidReason::InvalidFormat],
        'account code split' => ['123456789R T0001', GenericInvalidReason::InvalidFormat],
        'partial grouping before token' => ['123456789 RT0001', GenericInvalidReason::InvalidFormat],
        'partial grouping after token' => ['123456789RT 0001', GenericInvalidReason::InvalidFormat],
        'double space before token' => ['123456789  RT 0001', GenericInvalidReason::InvalidFormat],
        'double space after token' => ['123456789 RT  0001', GenericInvalidReason::InvalidFormat],
        'internal BN grouping' => ['123 456 789 RT 0001', GenericInvalidReason::InvalidFormat],
        'internal reference grouping' => ['123456789 RT 00 01', GenericInvalidReason::InvalidFormat],
        'tabs around token' => ["123456789\tRT\t0001", GenericInvalidReason::InvalidFormat],
        'LF around token' => ["123456789\nRT\n0001", GenericInvalidReason::InvalidFormat],
        'CR around token' => ["123456789\rRT\r0001", GenericInvalidReason::InvalidFormat],
        'VT around token' => ["123456789\vRT\v0001", GenericInvalidReason::InvalidFormat],
        'FF around token' => ["123456789\fRT\f0001", GenericInvalidReason::InvalidFormat],
        'hyphenated' => ['123456789-RT-0001', GenericInvalidReason::InvalidFormat],
        'slashes' => ['123456789/RT/0001', GenericInvalidReason::InvalidFormat],
        'punctuation' => ['123456789.RT.0001', GenericInvalidReason::InvalidFormat],
        'plus sign' => ['+123456789RT0001', GenericInvalidReason::InvalidFormat],
        'scientific notation' => ['12345678e0RT0001', GenericInvalidReason::InvalidFormat],
        'trailing token' => ['123456789RT0001 GST', GenericInvalidReason::InvalidFormat],
        'trailing digits' => ['123456789RT00010000', GenericInvalidReason::InvalidLength],
        'embedded NUL' => ["123456789RT00\0001", GenericInvalidReason::InvalidFormat],
        'outer NUL' => ["\000123456789RT0001\000", GenericInvalidReason::InvalidFormat],
        'fullwidth BN' => ['１２３４５６７８９RT0001', GenericInvalidReason::InvalidFormat],
        'Arabic BN' => ['١٢٣٤٥٦٧٨٩RT0001', GenericInvalidReason::InvalidFormat],
        'fullwidth reference' => ['123456789RT０００１', GenericInvalidReason::InvalidFormat],
        'Unicode token' => ['123456789ＲＴ0001', GenericInvalidReason::InvalidFormat],
        'nonbreaking internal spaces' => ["123456789\u{00A0}RT\u{00A0}0001", GenericInvalidReason::InvalidFormat],
        'nonbreaking outer spaces' => ["\u{00A0}123456789RT0001\u{00A0}", GenericInvalidReason::InvalidFormat],
        'em outer spaces' => ["\u{2003}123456789RT0001\u{2003}", GenericInvalidReason::InvalidFormat],
        'zero-width space' => ["123456789RT\u{200B}0001", GenericInvalidReason::InvalidFormat],
        'information separator' => ["\x1c123456789RT0001\x1c", GenericInvalidReason::InvalidFormat],
    ];
}
