<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\BR\Cpf;

use Stdnum\GenericInvalidReason;

/**
 * Authored before production from RFB REGRA_VALIDA_CPF (e-Financeira).
 * The RFB arithmetic illustration is published example data; all other bodies
 * are constructed sparse digits, never a person/registration dataset.
 */
final class TestVectors
{
    /** value, first ascending sum/remainder/control, second ascending sum/remainder/control. */
    public const CHECKSUM = [
        'synthetic-1' => ['00000000191', 9, 9, '9', 89, 1, '1'],
        'synthetic-2' => ['00000000272', 18, 7, '7', 79, 2, '2'],
        'synthetic-3' => ['00000000353', 27, 5, '5', 69, 3, '3'],
        'synthetic-4' => ['00000000434', 36, 3, '3', 59, 4, '4'],
        'synthetic-5' => ['00000000515', 45, 1, '1', 49, 5, '5'],
        'synthetic-first-remainder-ten' => ['00000000604', 54, 10, '0', 48, 4, '4'],
        'synthetic-7' => ['00000000787', 63, 8, '8', 128, 7, '7'],
        'synthetic-8' => ['00000000868', 72, 6, '6', 118, 8, '8'],
        'synthetic-9' => ['00000000949', 81, 4, '4', 108, 9, '9'],
        'synthetic-13' => ['00000001325', 35, 2, '2', 49, 5, '5'],
        'synthetic-first-remainder-zero' => ['00000001406', 44, 0, '0', 39, 6, '6'],
        'synthetic-second-remainder-ten' => ['00000001830', 80, 3, '3', 98, 10, '0'],
        'synthetic-second-remainder-zero' => ['00000001910', 89, 1, '1', 88, 0, '0'],
        'RFB-arithmetic-illustration' => ['28001238938', 201, 3, '3', 195, 8, '8'],
    ];

    public const PRESENTATION = [
        'compact' => ['28001238938', '28001238938', '2*********8', '280.012.389-38'],
        'printed' => ['280.012.389-38', '28001238938', '2*********8', '280.012.389-38'],
        'leading-zeros' => ['000.000.001-91', '00000000191', '0*********1', '000.000.001-91'],
        'ASCII-envelope' => [" \t\n\r\v\f000.000.001-91\f\v\r\n\t ", '00000000191', '0*********1', '000.000.001-91'],
    ];

    public const INVALID_FORMAT = [
        '', ' ', "\t\n\r\v\f", 'CPF28001238938', 'BR28001238938', '+28001238938', '-28001238938',
        '280 012 389 38', '280-012-389-38', '280.012.389.38', '280012389-38', '280.012.38938',
        '28.001.2389-38', '280..012.389-38', '.28001238938', '28001238938.',
        '280,012,389-38', '280/012/389-38', '280_012_389_38', '280.012.389–38',
        '2800123893A', 'O0000000191', '２８００１２３８９３８', '٢٨٠٠١٢٣٨٩٣٨',
        "28001238938\0", "\000000000191", "280\t01238938", "280\n01238938",
        "\xc2\xa028001238938", "28001238938\xc2\xa0", "280\xc2\xa001238938",
        "\xe2\x80\x8328001238938", "28001238938\x1c", "28001238938\x7f",
        '280.012.389-3', '280.012.389-388',
    ];

    public const INVALID_LENGTH = ['0', '2800123893', '280012389388', '000000000', '0000000000', '000000000000'];

    public static function invalid(): array
    {
        $rows = [];
        foreach ([
            [self::INVALID_FORMAT, GenericInvalidReason::InvalidFormat],
            [self::INVALID_LENGTH, GenericInvalidReason::InvalidLength],
            [['00000000192', '00000000181', '28001238939', '28001238928'], GenericInvalidReason::InvalidChecksum],
            [array_map(static fn (int $digit): string => str_repeat((string) $digit, 11), range(0, 9)), GenericInvalidReason::InvalidComponent],
        ] as [$inputs, $reason]) {
            foreach ($inputs as $input) {
                $rows[$reason->name.'-'.count($rows)] = [$input, $reason];
            }
        }

        return $rows;
    }

    /** Expanded ascending RFB equation, independent of production's descending MOD11. */
    public static function firstSum(string $body): int
    {
        return (int) $body[0] + 2 * (int) $body[1] + 3 * (int) $body[2]
            + 4 * (int) $body[3] + 5 * (int) $body[4] + 6 * (int) $body[5]
            + 7 * (int) $body[6] + 8 * (int) $body[7] + 9 * (int) $body[8];
    }

    public static function secondSum(string $body, string $first): int
    {
        return (int) $body[1] + 2 * (int) $body[2] + 3 * (int) $body[3]
            + 4 * (int) $body[4] + 5 * (int) $body[5] + 6 * (int) $body[6]
            + 7 * (int) $body[7] + 8 * (int) $body[8] + 9 * (int) $first;
    }

    public static function controls(string $body): string
    {
        $first = (string) ((self::firstSum($body) % 11) % 10);

        return $first.((self::secondSum($body, $first) % 11) % 10);
    }
}
