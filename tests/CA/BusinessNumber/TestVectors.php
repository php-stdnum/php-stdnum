<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\CA\BusinessNumber;

use Stdnum\GenericInvalidReason;

/**
 * Independently authored nine-digit FORMAT examples, frozen before production.
 * 123456789 is the GC/CRA illustration, not a checksum or issued-number witness.
 * The other strings are lexical constructions; none is claimed unassigned,
 * reserved, issuer-valid, a business identity or a registered tax account.
 */
final class TestVectors
{
    /** Input, canonical text, masked text. Every zero is significant. */
    public const VALID = [
        'government format illustration' => ['123456789', '123456789', '1*******9'],
        'leading zero' => ['012345678', '012345678', '0*******8'],
        'all zero lexical endpoint' => ['000000000', '000000000', '0*******0'],
        'all nine lexical endpoint' => ['999999999', '999999999', '9*******9'],
        'interior zeros' => ['100000009', '100000009', '1*******9'],
        'outer ASCII whitespace' => [" \t\n\r\v\f012345678\f\v\r\n\t ", '012345678', '0*******8'],
    ];

    /** Character errors precede width; only nonempty ASCII digits reach length. */
    public const INVALID = [
        'empty' => ['', GenericInvalidReason::InvalidFormat],
        'ASCII whitespace only' => [" \t\n\r\v\f", GenericInvalidReason::InvalidFormat],
        'eight digits' => ['12345678', GenericInvalidReason::InvalidLength],
        'ten digits' => ['1234567890', GenericInvalidReason::InvalidLength],
        'one zero' => ['0', GenericInvalidReason::InvalidLength],
        'unpadded eight digits' => ['01234567', GenericInvalidReason::InvalidLength],
        'country prefix' => ['CA123456789', GenericInvalidReason::InvalidFormat],
        'GST HST program account' => ['123456789RT0001', GenericInvalidReason::InvalidFormat],
        'printed GST HST program account' => ['123456789 RT 0001', GenericInvalidReason::InvalidFormat],
        'payroll program account' => ['123456789RP0001', GenericInvalidReason::InvalidFormat],
        'corporate program account' => ['123456789RC0001', GenericInvalidReason::InvalidFormat],
        'internal single space' => ['123 456789', GenericInvalidReason::InvalidFormat],
        'internal grouped spaces' => ['123 456 789', GenericInvalidReason::InvalidFormat],
        'hyphenated' => ['123-456-789', GenericInvalidReason::InvalidFormat],
        'internal tab' => ["123\t456789", GenericInvalidReason::InvalidFormat],
        'internal LF' => ["123\n456789", GenericInvalidReason::InvalidFormat],
        'internal CR' => ["123\r456789", GenericInvalidReason::InvalidFormat],
        'internal VT' => ["123\v456789", GenericInvalidReason::InvalidFormat],
        'internal FF' => ["123\f456789", GenericInvalidReason::InvalidFormat],
        'fullwidth digits' => ['１２３４５６７８９', GenericInvalidReason::InvalidFormat],
        'Arabic decimal digits' => ['١٢٣٤٥٦٧٨٩', GenericInvalidReason::InvalidFormat],
        'mixed Unicode digit' => ['12345678９', GenericInvalidReason::InvalidFormat],
        'embedded NUL' => ["1234\00056789", GenericInvalidReason::InvalidFormat],
        'outer NUL' => ["\000123456789\000", GenericInvalidReason::InvalidFormat],
        'nonbreaking spaces' => ["\u{00A0}123456789\u{00A0}", GenericInvalidReason::InvalidFormat],
        'em spaces' => ["\u{2003}123456789\u{2003}", GenericInvalidReason::InvalidFormat],
        'zero width spaces' => ["\u{200B}123456789\u{200B}", GenericInvalidReason::InvalidFormat],
        'ASCII information separators' => ["\x1c123456789\x1c", GenericInvalidReason::InvalidFormat],
        'plus sign' => ['+123456789', GenericInvalidReason::InvalidFormat],
        'decimal point' => ['12345678.9', GenericInvalidReason::InvalidFormat],
        'comma' => ['123,456,789', GenericInvalidReason::InvalidFormat],
        'slashes' => ['123/456/789', GenericInvalidReason::InvalidFormat],
        'letters at wrong width' => ['ABC', GenericInvalidReason::InvalidFormat],
        'scientific notation' => ['12345678e0', GenericInvalidReason::InvalidFormat],
    ];

    /**
     * Previously reviewed synthetic fixtures, without new issuer queries.
     * Coexisting lexical matches prove no holder, issuer or jurisdiction identity.
     */
    public const OVERLAPS = [
        'SIN' => [\Stdnum\CA\Sin::class, '000000018'],
        'ITN' => [\Stdnum\CA\Itn::class, '080000000'],
        'TTN' => [\Stdnum\CA\Ttn::class, '010000000'],
        'US SSN' => [\Stdnum\US\Ssn::class, '001010001'],
        'US EIN' => [\Stdnum\US\Ein::class, '001000001'],
        'AU ACN' => [\Stdnum\AU\Acn::class, '123456780'],
        'AU ARBN' => [\Stdnum\AU\Arbn::class, '010000003'],
        'AU TFN' => [\Stdnum\AU\Tfn::class, '000000019'],
        'NO organisation' => [\Stdnum\NO\Organisasjonsnummer::class, '100000008'],
        'US ITIN' => [\Stdnum\US\Itin::class, '900500000'],
        'US ATIN' => [\Stdnum\US\Atin::class, '900930000'],
        'BG VAT company' => [\Stdnum\BG\Vat::class, '700000007'],
        'DE VAT' => [\Stdnum\DE\Vat::class, '135792460'],
        'EE VAT' => [\Stdnum\EE\Vat::class, '123456780'],
        'GR VAT' => [\Stdnum\GR\Vat::class, '060000009'],
        'LT VAT' => [\Stdnum\LT\Vat::class, '210000011'],
        'NL BSN' => [\Stdnum\NL\Bsn::class, '111222333'],
        'PT VAT' => [\Stdnum\PT\Vat::class, '111111110'],
    ];
}
