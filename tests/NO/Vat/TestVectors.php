<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\NO\Vat;

use Stdnum\GenericInvalidReason;

/**
 * Independent controls for the Norwegian VAT number.
 * The issuer's worked body 12345678 has products 3,4,21,24,25,24,21,16:
 * sum138, residue6, control5. Other numeric cores are algorithm-constructed.
 * None is evidence of issuance, reservation or VAT registration.
 */
final class TestVectors
{
    public const VALID = [
        'presentation-1' => ['123456785MVA', '123456785MVA', '123 456 785 MVA', '1*******5MVA'],
        'presentation-2' => ['123 456 785 MVA', '123456785MVA', '123 456 785 MVA', '1*******5MVA'],
        'presentation-3' => ['NO123456785MVA', '123456785MVA', '123 456 785 MVA', '1*******5MVA'],
        'presentation-4' => ['no 123 456 785 mva', '123456785MVA', '123 456 785 MVA', '1*******5MVA'],
        'presentation-5' => ['123456785 MVA (VAT)', '123456785MVA', '123 456 785 MVA', '1*******5MVA'],
        'presentation-6' => ['NO 123 456 785 MVA(VAT)', '123456785MVA', '123 456 785 MVA', '1*******5MVA'],
        'presentation-7' => ['no 000 000 019 mva', '000000019MVA', '000 000 019 MVA', '0*******9MVA'],
        'presentation-8' => ['NO 000 000 019 MVA (VAT)', '000000019MVA', '000 000 019 MVA', '0*******9MVA'],
        'presentation-9' => ['100000040MVA', '100000040MVA', '100 000 040 MVA', '1*******0MVA'],
        'presentation-10' => ['000000000MVA', '000000000MVA', '000 000 000 MVA', '0*******0MVA'],
        'presentation-11' => ["\tNo\r1 2\t3\n4\r5\v6\f7 8 5\tmVa\f(vAt)\n", '123456785MVA', '123 456 785 MVA', '1*******5MVA'],
    ];
    public const INVALID_FORMAT = [
        '',
        ' ',
        '123456785',
        'NO123456785',
        '123456785VAT',
        'NO123456785VAT',
        'MVA123456785',
        '123456785MVAMVA',
        'SE123456785MVA',
        'N O123456785MVA',
        'NO123456785M V A',
        '123456785MVA(V A T)',
        '123456785MVA( VAT)',
        '123456785MVA(VAT )',
        '123456785MVA(VAT',
        '123456785MVA VAT)',
        '123456785MVA((VAT))',
        '123456785MVA(VAT)(VAT)',
        '123456785MVA NO',
        '123456785MVA extra',
        '123.456.785MVA',
        '123-456-785MVA',
        '+123456785MVA',
        '１２３４５６７８５MVA',
        '١٢٣٤٥٦٧٨٥MVA',
        "123\xc2\xa0456785MVA",
        "123\xe2\x80\x83456785MVA",
        "123\xc2\x85456785MVA",
        "123\x00456785MVA",
        "123\x1c456785MVA",
        '12345678MVA(VAT',
        '12345678MVX',
    ];

    public const INVALID_LENGTH = [
        'MVA',
        'NO MVA',
        'MVA (VAT)',
        'no mva(vat)',
        '1 MVA',
        '12345678MVA',
        '1234567850MVA',
        'NO 123 456 78 MVA (VAT)',
    ];

    /** Body10000013: 3 + 3 + 6 = 12; residue1 needs control10, not a digit. */
    public const INVALID_CHECKSUM = [
        '123456784MVA',
        '100000130MVA',
        '100000131MVA',
        '100000132MVA',
        '100000133MVA',
        '100000134MVA',
        '100000135MVA',
        '100000136MVA',
        '100000137MVA',
        '100000138MVA',
        '100000139MVA',
        ' no 123 456 784 mva (vat) ',
    ];

    public static function invalid(): array
    {
        $rows = [];
        foreach ([
            [self::INVALID_FORMAT, GenericInvalidReason::InvalidFormat],
            [self::INVALID_LENGTH, GenericInvalidReason::InvalidLength],
            [self::INVALID_CHECKSUM, GenericInvalidReason::InvalidChecksum],
        ] as [$inputs, $reason]) {
            foreach ($inputs as $input) {
                $rows[$reason->name.'-'.count($rows)] = [$input, $reason];
            }
        }

        return $rows;
    }
}
