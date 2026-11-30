<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\CA\Itn;

use Stdnum\GenericInvalidReason;

/**
 * Independently constructed FORMAT examples fixed before the implementation.
 * CRA T4FHSA rejection code 48 identifies ITN as nine digits beginning 08/09.
 * No value is an issued-number witness, reserved value or guaranteed unassigned.
 * No checksum, allocation or holder property is claimed or inferred.
 */
final class TestVectors
{
    /** Input, canonical text and masked text; every zero remains significant. */
    public const VALID = [
        '08 lower endpoint' => ['080000000', '080000000', '0*******0'],
        '08 upper endpoint' => ['089999999', '089999999', '0*******9'],
        '09 lower endpoint' => ['090000000', '090000000', '0*******0'],
        '09 upper endpoint' => ['099999999', '099999999', '0*******9'],
        'internal zeros' => ['080010002', '080010002', '0*******2'],
        'leading-zero collision illustration' => ['080000003', '080000003', '0*******3'],
        'all outer ASCII whitespace bytes' => [" \t\n\r\v\f090000000\f\v\r\n\t ", '090000000', '0*******0'],
    ];

    /** The prefix component is judged only after ASCII characters and width. */
    public const INVALID = [
        'TTN 01 prefix' => ['010000000', GenericInvalidReason::InvalidComponent],
        'TTN 03 prefix' => ['030000000', GenericInvalidReason::InvalidComponent],
        'wrong 07 prefix' => ['070000000', GenericInvalidReason::InvalidComponent],
        'nonzero first digit' => ['100000000', GenericInvalidReason::InvalidComponent],
        'empty' => ['', GenericInvalidReason::InvalidFormat],
        'whitespace only' => [" \t\r\n\v\f", GenericInvalidReason::InvalidFormat],
        'eight digits' => ['08000000', GenericInvalidReason::InvalidLength],
        'ten digits' => ['0800000000', GenericInvalidReason::InvalidLength],
        'missing leading zero' => ['80000000', GenericInvalidReason::InvalidLength],
        'wrong prefix with wrong width' => ['10000000', GenericInvalidReason::InvalidLength],
        'one zero' => ['0', GenericInvalidReason::InvalidLength],
        'fullwidth digits' => ['０８０００００００', GenericInvalidReason::InvalidFormat],
        'Arabic digits' => ['٠٨٠٠٠٠٠٠٠', GenericInvalidReason::InvalidFormat],
        'mixed Unicode digit' => ['08000000０', GenericInvalidReason::InvalidFormat],
        'hyphen grouping' => ['080-000-000', GenericInvalidReason::InvalidFormat],
        'space grouping' => ['080 000 000', GenericInvalidReason::InvalidFormat],
        'internal tab' => ["080\t000000", GenericInvalidReason::InvalidFormat],
        'internal newline' => ["080000\n000", GenericInvalidReason::InvalidFormat],
        'internal carriage return' => ["080\r000000", GenericInvalidReason::InvalidFormat],
        'internal vertical tab' => ["080\v000000", GenericInvalidReason::InvalidFormat],
        'internal form feed' => ["080\f000000", GenericInvalidReason::InvalidFormat],
        'country prefix' => ['CA080000000', GenericInvalidReason::InvalidFormat],
        'plus sign' => ['+080000000', GenericInvalidReason::InvalidFormat],
        'decimal punctuation' => ['08000000.0', GenericInvalidReason::InvalidFormat],
        'slash punctuation' => ['080/000/000', GenericInvalidReason::InvalidFormat],
        'letter and wrong width' => ['08X', GenericInvalidReason::InvalidFormat],
        'outer NUL' => ["\000080000000\000", GenericInvalidReason::InvalidFormat],
        'internal NUL' => ["08000\0000000", GenericInvalidReason::InvalidFormat],
        'outer nonbreaking space' => ["\u{00A0}080000000\u{00A0}", GenericInvalidReason::InvalidFormat],
        'outer em space' => ["\u{2003}080000000\u{2003}", GenericInvalidReason::InvalidFormat],
        'outer zero-width space' => ["\u{200B}080000000\u{200B}", GenericInvalidReason::InvalidFormat],
        'outer information separator' => ["\x1c080000000\x1c", GenericInvalidReason::InvalidFormat],
    ];
}
