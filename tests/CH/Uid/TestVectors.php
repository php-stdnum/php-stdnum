<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\CH\Uid;

use Stdnum\GenericInvalidReason;

/**
 * Independent controls for the Swiss UID checksum.
 * The two source-worked illustrations and scalar-product synthetic specimens
 * establish the documented equation, never issuance or reservation.
 */
final class TestVectors
{
    public const ARITHMETIC = [
        ['99999999', 324, 5, 6],
        ['10932255', 109, 10, 1],
        ['12345678', 168, 3, 8],
        ['10000000', 5, 5, 6],
        ['10000007', 33, 0, 0],
        ['10000022', 23, 1, null],
        ['99999997', 316, 8, 3],
        ['99999998', 320, 1, null],
        ['00000000', 0, 0, 0],
        ['00000001', 4, 4, 7],
        ['00000003', 12, 1, null],
        ['09999999', 279, 4, 7],
    ];

    public const VALID = [
        'presentation-1' => ['CHE999999996', 'CHE999999996', 'CHE-999.999.996', 'CHE9*******6'],
        'presentation-2' => ['CHE109322551', 'CHE109322551', 'CHE-109.322.551', 'CHE1*******1'],
        'presentation-3' => ['CHE123456788', 'CHE123456788', 'CHE-123.456.788', 'CHE1*******8'],
        'presentation-4' => ['CHE100000006', 'CHE100000006', 'CHE-100.000.006', 'CHE1*******6'],
        'presentation-5' => ['CHE100000070', 'CHE100000070', 'CHE-100.000.070', 'CHE1*******0'],
        'presentation-6' => ['CHE999999973', 'CHE999999973', 'CHE-999.999.973', 'CHE9*******3'],
        'presentation-7' => ['CHE000000000', 'CHE000000000', 'CHE-000.000.000', 'CHE0*******0'],
        'presentation-8' => ['CHE000000017', 'CHE000000017', 'CHE-000.000.017', 'CHE0*******7'],
        'presentation-9' => ['CHE099999997', 'CHE099999997', 'CHE-099.999.997', 'CHE0*******7'],
        'presentation-10' => ['CHE-123.456.788', 'CHE123456788', 'CHE-123.456.788', 'CHE1*******8'],
        'presentation-11' => ['che123456788', 'CHE123456788', 'CHE-123.456.788', 'CHE1*******8'],
        'presentation-12' => ["\t\n cHe-000.000.017\r\v\f", 'CHE000000017', 'CHE-000.000.017', 'CHE0*******7'],
    ];

    public const INVALID_FORMAT = [
        '', ' ', '123456788', 'CH123456788', 'CH-123.456.788', 'ADM123456788',
        'DE123456788', 'UID123456788', 'CHE 123456788', 'C HE123456788',
        'CHE123.456.788', 'CHE-123456788', 'CHE-123-456-788', 'CHE-123,456,788',
        'CHE/123/456/788', 'CHE--123.456.788', 'CHE-123..456.788', 'CHE-.123.456788',
        'CHE-12.3456.788', 'CHE-1234.56.788', 'CHE-123.4567.88', 'CHE-123.456.78A',
        'CHE12345678A', 'CHE123456788MWST', 'CHE123456788 TVA', 'CHE123456788 IVA',
        'urn:oid:2.16.756.5.35:CHE123456788', 'https://uid.admin.ch/CHE123456788',
        'CHE+123456788', 'CHE１２３４５６７８８', 'CHE١٢٣٤٥٦٧٨٨',
        "CHE123\x00456788", "\x00CHE123456788", "CHE123456788\x00",
        "\xc2\xa0CHE123456788", "CHE123456788\xe2\x80\x83", 'CHE12345678X',
        'XX12345678', 'CHE-12.3456.78X', 'CHE123456789 extra',
    ];

    public const INVALID_LENGTH = [
        'CHE', 'che', 'CHE1', 'CHE12345678', 'CHE1234567880',
        'CHE-12.345.678', 'CHE-1234.567.880', 'CHE-1.2.3',
    ];

    public const INVALID_CHECKSUM = [
        'CHE123456789', 'CHE123456787', 'CHE000000001', 'CHE-123.456.789',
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
        foreach (['10000022', '99999998', '00000003'] as $body) {
            foreach (range(0, 9) as $digit) {
                $rows['unusable-'.$body.'-'.$digit] = ['CHE'.$body.$digit, GenericInvalidReason::InvalidChecksum];
            }
        }

        return $rows;
    }
}
