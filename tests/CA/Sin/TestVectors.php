<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\CA\Sin;

use Stdnum\GenericInvalidReason;

/**
 * Structural arithmetic illustrations, frozen before the SIN implementation.
 * None is an issued-person specimen or a claim of non-assignment/reservation.
 * The left-to-right body equation and literal sums are independent of src/.
 */
final class TestVectors
{
    /** Complete text, transformed first-eight sum, completing final digit. */
    public const CHECKSUM = [
        'control-0' => ['100000090', 10, '0'],
        'control-1' => ['100000041', 9, '1'],
        'control-2' => ['100000082', 8, '2'],
        'control-3' => ['100000033', 7, '3'],
        'control-4' => ['100000074', 6, '4'],
        'control-5' => ['100000025', 5, '5'],
        'control-6' => ['100000066', 4, '6'],
        'control-7' => ['100000017', 3, '7'],
        'control-8' => ['100000058', 2, '8'],
        'control-9' => ['100000009', 1, '9'],
        'supplied-illustration' => ['123456782', 38, '2'],
        'double-nine-adjustment' => ['193456787', 43, '7'],
        'leading-zero-body' => ['000000018', 2, '8'],
        'initial-zero-broad-domain' => ['012345674', 26, '4'],
        'initial-eight-broad-domain' => ['812345676', 34, '6'],
        'initial-nine-no-status-inference' => ['912345675', 35, '5'],
        'all-nines-body' => ['999999998', 72, '8'],
    ];

    public const PRESENTATION = [
        'compact' => ['123456782', '123456782', '1*******2', '123-456-782'],
        'three-hyphen-groups' => ['123-456-782', '123456782', '1*******2', '123-456-782'],
        'three-space-groups' => ['123 456 782', '123456782', '1*******2', '123-456-782'],
        'outer-six-ASCII' => [" \t\n\r\v\f123-456-782\f\v\r\n\t ", '123456782', '1*******2', '123-456-782'],
        'leading-zeros-compact' => ['000000018', '000000018', '0*******8', '000-000-018'],
        'leading-zeros-hyphens' => ['000-000-018', '000000018', '0*******8', '000-000-018'],
        'leading-zeros-spaces' => ['000 000 018', '000000018', '0*******8', '000-000-018'],
        'prefix-zero' => ['012 345 674', '012345674', '0*******4', '012-345-674'],
        'prefix-eight' => ['812-345-676', '812345676', '8*******6', '812-345-676'],
        'prefix-nine' => ['912 345 675', '912345675', '9*******5', '912-345-675'],
    ];

    public const INVALID_FORMAT = [
        '', ' ', "\t\n\r\v\f", 'SIN123456782', 'CA123456782', 'CAN123456782',
        '123-456 782', '123 456-782', '123--456-782', '123  456 782',
        '123456-782', '123-456782', '12-345-6782', '1234-56-782',
        '123-456-78', '123-456-7820', '123 456 78', '123 456 7820',
        '1 2 3 4 5 6 7 8 2', '123.456.782', '123/456/782',
        '-123456782', '+123456782', '123456782-', '12345678Z',
        '１２３４５６７８２', '١٢٣٤٥٦٧٨٢', '123–456–782', '123—456—782',
        '123−456−782', '123‑456‑782', '123﹣456﹣782',
        "123\t456\t782", "123\n456\n782", "123\r456\r782", "123\v456\v782", "123\f456\f782",
        "\0".'123456782', "123456782\0", "123\0".'456782', "123\x1c456782", "123456782\x7f",
        "\xc2\xa0123456782", "123456782\xc2\xa0", "123\xc2\xa0456\xc2\xa0782",
        "123\xe2\x80\x83456 782", "\xef\xbb\xbf123456782", 'T12345678', '123456789RP0001',
    ];

    public const INVALID_LENGTH = [
        '0', '1', '123', '12345678', '1234567820', '00000000', '0000000000', '12345678901',
    ];

    /** Right shape but the opposite alternating orientation or wrong control. */
    public const INVALID_CHECKSUM = [
        '123456780', '123456781', '193456789', '123456786', '100000008',
        '100000099', '012345679', '812345672', '912345670', '000000019',
        '000000001', '999999999', '123-456-781', '123 456 781',
    ];

    public static function invalid(): array
    {
        $rows = [];
        foreach ([
            [self::INVALID_FORMAT, GenericInvalidReason::InvalidFormat],
            [self::INVALID_LENGTH, GenericInvalidReason::InvalidLength],
            [['000000000', '000-000-000', '000 000 000'], GenericInvalidReason::InvalidComponent],
            [self::INVALID_CHECKSUM, GenericInvalidReason::InvalidChecksum],
        ] as [$inputs, $reason]) {
            foreach ($inputs as $input) {
                $rows[$reason->name.'-'.count($rows)] = [$input, $reason];
            }
        }

        return $rows;
    }

    /** First-eight equation, left to right: double positions 2, 4, 6 and 8. */
    public static function bodySum(string $body): int
    {
        $digits = array_map('intval', str_split($body));

        return $digits[0] + self::decimalSum(2 * $digits[1])
            + $digits[2] + self::decimalSum(2 * $digits[3])
            + $digits[4] + self::decimalSum(2 * $digits[5])
            + $digits[6] + self::decimalSum(2 * $digits[7]);
    }

    public static function control(string $body): string
    {
        return (string) ((10 - self::bodySum($body) % 10) % 10);
    }

    /** Independent complete-number congruence, with the check digit undoubled. */
    public static function fullSum(string $value): int
    {
        $sum = 0;
        foreach (str_split(strrev($value)) as $offset => $digit) {
            $product = (int) $digit * ($offset % 2 === 0 ? 1 : 2);
            $sum += intdiv($product, 10) + $product % 10;
        }

        return $sum;
    }

    private static function decimalSum(int $product): int
    {
        return array_sum(array_map('intval', str_split((string) $product)));
    }
}
