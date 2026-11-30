<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\CA\Ttn;

use Stdnum\GenericInvalidReason;

/**
 * Independently constructed FORMAT examples fixed before the implementation.
 * CRA TFSA rejection code 49 identifies TTN as nine digits beginning 01/03;
 * current NETFILE separately names those TTN prefixes. Retired error codes do
 * not prove expiry or abolition. No example proves issuance or non-assignment.
 */
final class TestVectors
{
    /** Input, canonical text and masked text; every zero remains significant. */
    public const VALID = [
        '01 lower endpoint' => ['010000000', '010000000', '0*******0'],
        '01 upper endpoint' => ['019999999', '019999999', '0*******9'],
        '03 lower endpoint' => ['030000000', '030000000', '0*******0'],
        '03 upper endpoint' => ['039999999', '039999999', '0*******9'],
        'internal zeros' => ['030010002', '030010002', '0*******2'],
        'leading-zero collision illustration' => ['010000008', '010000008', '0*******8'],
        'all outer ASCII whitespace bytes' => [" \t\n\r\v\f030000000\f\v\r\n\t ", '030000000', '0*******0'],
    ];

    /** The prefix component is judged only after ASCII characters and width. */
    public const INVALID = [
        'wrong 00 prefix' => ['000000000', GenericInvalidReason::InvalidComponent],
        'wrong 02 prefix' => ['020000000', GenericInvalidReason::InvalidComponent],
        'wrong 04 prefix' => ['040000000', GenericInvalidReason::InvalidComponent],
        'ITN 08 prefix' => ['080000000', GenericInvalidReason::InvalidComponent],
        'ITN 09 prefix' => ['090000000', GenericInvalidReason::InvalidComponent],
        'empty' => ['', GenericInvalidReason::InvalidFormat],
        'whitespace only' => [" \t\r\n\v\f", GenericInvalidReason::InvalidFormat],
        'eight digits' => ['01000000', GenericInvalidReason::InvalidLength],
        'ten digits' => ['0100000000', GenericInvalidReason::InvalidLength],
        'missing leading zero' => ['10000000', GenericInvalidReason::InvalidLength],
        'wrong prefix with wrong width' => ['99000000', GenericInvalidReason::InvalidLength],
        'one zero' => ['0', GenericInvalidReason::InvalidLength],
        'fullwidth digits' => ['０１０００００００', GenericInvalidReason::InvalidFormat],
        'Arabic digits' => ['٠١٠٠٠٠٠٠٠', GenericInvalidReason::InvalidFormat],
        'mixed Unicode digit' => ['01000000０', GenericInvalidReason::InvalidFormat],
        'hyphen grouping' => ['010-000-000', GenericInvalidReason::InvalidFormat],
        'space grouping' => ['010 000 000', GenericInvalidReason::InvalidFormat],
        'internal tab' => ["010\t000000", GenericInvalidReason::InvalidFormat],
        'internal newline' => ["010000\n000", GenericInvalidReason::InvalidFormat],
        'internal carriage return' => ["010\r000000", GenericInvalidReason::InvalidFormat],
        'internal vertical tab' => ["010\v000000", GenericInvalidReason::InvalidFormat],
        'internal form feed' => ["010\f000000", GenericInvalidReason::InvalidFormat],
        'country prefix' => ['CA010000000', GenericInvalidReason::InvalidFormat],
        'plus sign' => ['+010000000', GenericInvalidReason::InvalidFormat],
        'decimal punctuation' => ['01000000.0', GenericInvalidReason::InvalidFormat],
        'slash punctuation' => ['010/000/000', GenericInvalidReason::InvalidFormat],
        'letter and wrong width' => ['01X', GenericInvalidReason::InvalidFormat],
        'outer NUL' => ["\000010000000\000", GenericInvalidReason::InvalidFormat],
        'internal NUL' => ["01000\0000000", GenericInvalidReason::InvalidFormat],
        'outer nonbreaking space' => ["\u{00A0}010000000\u{00A0}", GenericInvalidReason::InvalidFormat],
        'outer em space' => ["\u{2003}010000000\u{2003}", GenericInvalidReason::InvalidFormat],
        'outer zero-width space' => ["\u{200B}010000000\u{200B}", GenericInvalidReason::InvalidFormat],
        'outer information separator' => ["\x1c010000000\x1c", GenericInvalidReason::InvalidFormat],
    ];
}
