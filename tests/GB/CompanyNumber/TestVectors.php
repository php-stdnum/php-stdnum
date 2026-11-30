<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\GB\CompanyNumber;

use Stdnum\GenericInvalidReason;

/**
 * Source-first synthetic representation specimens, frozen before production.
 * COM40011 supplies numeric/two-alpha-prefix plus alphanumeric-suffix shapes;
 * the Companies House lookup supplies numeric zero-padding; COM100 and registrar
 * evidence supply historical R and NILLP branches. These are constructed texts,
 * never copied issued registrations or assertions about assignment/legal form.
 */
final class TestVectors
{
    public const VALID = [
        'numeric-all-zero' => ['00000000', '00000000', '0******0'],
        'numeric-one-digit' => ['7', '00000007', '0******7'],
        'numeric-two-digits' => ['73', '00000073', '0******3'],
        'numeric-three-digits' => ['731', '00000731', '0******1'],
        'numeric-four-digits' => ['7312', '00007312', '0******2'],
        'numeric-five-digits' => ['73124', '00073124', '0******4'],
        'numeric-six-digits' => ['731246', '00731246', '0******6'],
        'numeric-seven-digits' => ['7312468', '07312468', '0******8'],
        'numeric-zero-short' => ['0', '00000000', '0******0'],
        'numeric-leading-zeros-short' => ['0007', '00000007', '0******7'],
        'numeric-historical-zeros' => ['00007312', '00007312', '0******2'],
        'numeric-modern-one' => ['19999999', '19999999', '1******9'],
        'numeric-first-two' => ['29999999', '29999999', '2******9'],
        'numeric-first-three' => ['39999999', '39999999', '3******9'],
        'numeric-first-four' => ['49999999', '49999999', '4******9'],
        'numeric-first-five' => ['59999999', '59999999', '5******9'],
        'numeric-first-six' => ['69999999', '69999999', '6******9'],
        'numeric-first-seven' => ['79999999', '79999999', '7******9'],
        'numeric-first-eight' => ['89999999', '89999999', '8******9'],
        'numeric-first-nine' => ['99999999', '99999999', '9******9'],
        'scottish-prefix' => ['SC073124', 'SC073124', 'S******4'],
        'northern-ireland-prefix' => ['NI073124', 'NI073124', 'N******4'],
        'england-wales-llp-prefix' => ['OC073124', 'OC073124', 'O******4'],
        'scottish-llp-prefix' => ['SO073124', 'SO073124', 'S******4'],
        'northern-ireland-llp-prefix' => ['NC073124', 'NC073124', 'N******4'],
        'limited-partnership-prefix' => ['LP073124', 'LP073124', 'L******4'],
        'overseas-registration-prefix' => ['FC073124', 'FC073124', 'F******4'],
        'modern-category-prefix' => ['OE073124', 'OE073124', 'O******4'],
        'historic-single-prefix' => ['R0731246', 'R0731246', 'R******6'],
        'historic-r0-prefix' => ['R0007312', 'R0007312', 'R******2'],
        'historic-nillp' => ['NILLP731', 'NILLP731', 'N******1'],
        'registered-society-suffix' => ['RS07312R', 'RS07312R', 'R******R'],
        'provident-society-suffix' => ['IP07312R', 'IP07312R', 'I******R'],
        'scottish-partnership-suffix' => ['SL07312A', 'SL07312A', 'S******A'],
        'multi-letter-suffix-policy' => ['RS0731SC', 'RS0731SC', 'R******C'],
        'broad-prefix-policy' => ['ZZABC123', 'ZZABC123', 'Z******3'],
        'broad-nillp-alphanumeric-policy' => ['NILLPABC', 'NILLPABC', 'N******C'],
        'broad-suffix-policy' => ['AAZZZZZZ', 'AAZZZZZZ', 'A******Z'],
        'lowercase-ascii-policy' => ['rs07312r', 'RS07312R', 'R******R'],
        'outer-ascii-whitespace' => [" \t\r\n\v\fnillp731\f\v\n\r\t ", 'NILLP731', 'N******1'],
    ];

    public const INVALID_FORMAT = [
        '', ' ', "\t\r\n\f\v", '0731-2468', 'SC-73124', 'SC 73124',
        'SC073 124', 'SC07312/4', '+7312468', '73.12468', 'CRN:07312468', 'https://example.org/07312468',
        '１２３４５６７８', '١٢٣٤٥٦٧٨', 'ＳＣ073124', 'SС073124',
        "\xc2\xa007312468", "07312468\xc2\xa0", "SC073\x00124", "\x0007312468",
        "07312468\x00", "SC073\x7f124", "0731\t2468", "07312468\x1c",
    ];

    public const INVALID_LENGTH = [
        '073124689', '000000000', 'GB07312468', 'GBSC073124', 'UK07312468', 'SC07312', 'SC0731246', 'SC73124',
        'NI7', 'NC731', 'R731246', 'R07312468', 'NILLP73', 'NILLP0731',
        'RS0731R', 'IP0731246R', 'A', 'AB', 'ABCDEFGHI',
    ];

    public const INVALID_COMPONENT = [
        'A7312468', '1A731246', '0731246A', '7SC73124', 'R07312AA',
        '7ABCDEFG', '0000000A',
    ];

    public static function invalid(): array
    {
        $rows = [];
        foreach ([
            [self::INVALID_FORMAT, GenericInvalidReason::InvalidFormat],
            [self::INVALID_LENGTH, GenericInvalidReason::InvalidLength],
            [self::INVALID_COMPONENT, GenericInvalidReason::InvalidComponent],
        ] as [$inputs, $reason]) {
            foreach ($inputs as $input) {
                $rows[$reason->name.'-'.count($rows)] = [$input, $reason];
            }
        }

        return $rows;
    }
}
