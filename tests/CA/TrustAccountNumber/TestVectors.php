<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\CA\TrustAccountNumber;

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;

/**
 * Independent vectors derived from the CRA sources.
 * T12345678 is the CRA FAQ's lexical illustration; T00000000 is the T4013
 * administrative placeholder. Other values are independently composed lexical
 * boundaries, not issued specimens or issuer-qualified generated account numbers.
 * No value has been submitted to an authority.
 */
final class TestVectors
{
    /** Input, canonical text, printed text and masked text, independently fixed. */
    public const VALID = [
        'CRA illustration' => ['T12345678', 'T12345678', 'T12-3456-78', 'T*******8'],
        'printed illustration' => ['T12-3456-78', 'T12345678', 'T12-3456-78', 'T*******8'],
        'lowercase printed tolerance' => ['t12-3456-78', 'T12345678', 'T12-3456-78', 'T*******8'],
        'lowercase raw tolerance' => ['t12345678', 'T12345678', 'T12-3456-78', 'T*******8'],
        'leading zero' => ['T01234567', 'T01234567', 'T01-2345-67', 'T*******7'],
        'printed leading zero' => ['T01-2345-67', 'T01234567', 'T01-2345-67', 'T*******7'],
        'CRA missing-number placeholder' => ['T00000000', 'T00000000', 'T00-0000-00', 'T*******0'],
        'first nonzero numeric field' => ['T00000001', 'T00000001', 'T00-0000-01', 'T*******1'],
        'leading-zero upper boundary' => ['T09999999', 'T09999999', 'T09-9999-99', 'T*******9'],
        'numeric upper boundary' => ['T99999999', 'T99999999', 'T99-9999-99', 'T*******9'],
        'all six ASCII outer whitespace characters' => [" \t\n\r\v\ft12-3456-78\f\v\r\n\t ", 'T12345678', 'T12-3456-78', 'T*******8'],
    ];

    /** Input and reason; malformed grouping never becomes a raw-width failure. */
    public const INVALID = [
        'empty' => ['', GenericInvalidReason::InvalidFormat],
        'outer whitespace only' => [" \t\r\n\v\f", GenericInvalidReason::InvalidFormat],
        'missing T' => ['12345678', GenericInvalidReason::InvalidFormat],
        'wrong token' => ['X12345678', GenericInvalidReason::InvalidFormat],
        'wrong lowercase token' => ['x12345678', GenericInvalidReason::InvalidFormat],
        'T alone' => ['T', GenericInvalidReason::InvalidLength],
        'lowercase t alone' => ['t', GenericInvalidReason::InvalidLength],
        'seven numeric digits' => ['T1234567', GenericInvalidReason::InvalidLength],
        'nine numeric digits' => ['T123456789', GenericInvalidReason::InvalidLength],
        'one numeric digit' => ['T0', GenericInvalidReason::InvalidLength],
        '2-3-3 grouping' => ['T12-345-678', GenericInvalidReason::InvalidFormat],
        '3-3-2 grouping' => ['T123-456-78', GenericInvalidReason::InvalidFormat],
        'grouped short width' => ['T12-3456-7', GenericInvalidReason::InvalidFormat],
        'grouped long width' => ['T12-3456-789', GenericInvalidReason::InvalidFormat],
        'grouped missing numeric field' => ['T12--78', GenericInvalidReason::InvalidFormat],
        'single separator' => ['T12-345678', GenericInvalidReason::InvalidFormat],
        'extra separator' => ['T12-3456--78', GenericInvalidReason::InvalidFormat],
        'internal spaces' => ['T12 3456 78', GenericInvalidReason::InvalidFormat],
        'space after T' => ['T 12345678', GenericInvalidReason::InvalidFormat],
        'internal tab' => ["T12\t345678", GenericInvalidReason::InvalidFormat],
        'internal newline' => ["T1234\n5678", GenericInvalidReason::InvalidFormat],
        'internal carriage return' => ["T1234\r5678", GenericInvalidReason::InvalidFormat],
        'internal vertical tab' => ["T1234\v5678", GenericInvalidReason::InvalidFormat],
        'internal form feed' => ["T1234\f5678", GenericInvalidReason::InvalidFormat],
        'embedded NUL' => ["T1234\0005678", GenericInvalidReason::InvalidFormat],
        'leading NUL' => ["\000T12345678", GenericInvalidReason::InvalidFormat],
        'trailing NUL' => ["T12345678\000", GenericInvalidReason::InvalidFormat],
        'Unicode fullwidth digits' => ['T１２３４５６７８', GenericInvalidReason::InvalidFormat],
        'Unicode Arabic digits' => ['T١٢٣٤٥٦٧٨', GenericInvalidReason::InvalidFormat],
        'Unicode en dashes' => ['T12–3456–78', GenericInvalidReason::InvalidFormat],
        'Unicode nonbreaking hyphens' => ['T12‑3456‑78', GenericInvalidReason::InvalidFormat],
        'outer Unicode whitespace' => ["\u{00A0}T12345678\u{00A0}", GenericInvalidReason::InvalidFormat],
        'country prefix' => ['CAT12345678', GenericInvalidReason::InvalidFormat],
        'plus punctuation' => ['T+12345678', GenericInvalidReason::InvalidFormat],
        'slash punctuation' => ['T12/3456/78', GenericInvalidReason::InvalidFormat],
        'decimal punctuation' => ['T12.3456.78', GenericInvalidReason::InvalidFormat],
        'wrong token and width' => ['X1234567', GenericInvalidReason::InvalidFormat],
        'wrong token and grouping' => ['X12-3456-78', GenericInvalidReason::InvalidFormat],
        'bad character and width' => ['T123X', GenericInvalidReason::InvalidFormat],
        'whitespace around invalid lowercase layout' => [" \tt12-345-678\r\n", GenericInvalidReason::InvalidFormat],
    ];

    /** Original bytes, before trim, determine the resource refusal. */
    public static function oversized(): array
    {
        return [
            'trim could hide oversized original' => [str_repeat(' ', 120).'T12345678', InputRejection::TooLarge],
            'oversized wrong token' => ['X'.str_repeat('1', 128), InputRejection::TooLarge],
            'oversized raw numeric width' => ['T'.str_repeat('1', 128), InputRejection::TooLarge],
            'oversized forbidden bytes' => [str_repeat("\000", 129), InputRejection::TooLarge],
        ];
    }
}
