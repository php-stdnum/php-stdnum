<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\GB\Utr;

use Stdnum\GenericInvalidReason;

/**
 * Frozen before production from HMRC reference-checker's published equation.
 * 2234567890 is HMRC's technical illustration, never an issued-person claim.
 * The two other asymmetric examples were supplied as arithmetic illustrations.
 * Every sparse remainder specimen below is independently constructed, not issued
 * data and not output from the validator or Faker under test.
 */
final class TestVectors
{
    /** Input core, independent body sum, remainder, first control digit. */
    public const CHECKSUM = [
        'r0-zero-body' => ['2000000000', 0, 0, '2'],
        'r1-twelve' => ['1000000006', 12, 1, '1'],
        'r2-two' => ['9000000001', 2, 2, '9'],
        'r3-fourteen' => ['8000000007', 14, 3, '8'],
        'r4-four' => ['7000000002', 4, 4, '7'],
        'r5-sixteen' => ['6000000008', 16, 5, '6'],
        'r6-six' => ['5000000003', 6, 6, '5'],
        'r7-eighteen' => ['4000000009', 18, 7, '4'],
        'r8-eight' => ['3000000004', 8, 8, '3'],
        'r9-nine' => ['2000000030', 9, 9, '2'],
        'r10-ten' => ['1000000005', 10, 10, '1'],
        'HMRC-technical-illustration' => ['2234567890', 264, 0, '2'],
        'supplied-arithmetic-r1' => ['1955839661', 320, 1, '1'],
        'supplied-arithmetic-r8' => ['3282497350', 272, 8, '3'],
    ];

    /** Bounded library presentation policy within HMRC's supported visual spaces. */
    public const PRESENTATION = [
        'raw' => ['2234567890', '2234567890', '2********0', '22345 67890'],
        'five-five' => ['22345 67890', '2234567890', '2********0', '22345 67890'],
        'digit-spaces' => ['2 2 3 4 5 6 7 8 9 0', '2234567890', '2********0', '22345 67890'],
        'repeated-spaces' => ['223  4567   890', '2234567890', '2********0', '22345 67890'],
        'SA-leading-K' => ['K2234567890', '2234567890', '2********0', '22345 67890'],
        'SA-trailing-K' => ['2234567890K', '2234567890', '2********0', '22345 67890'],
        'SA-leading-k' => ['k2234567890', '2234567890', '2********0', '22345 67890'],
        'SA-trailing-k' => ['2234567890k', '2234567890', '2********0', '22345 67890'],
        'SA-leading-spaced' => ['k 22345 67890', '2234567890', '2********0', '22345 67890'],
        'SA-trailing-spaced' => ['22345 67890 k', '2234567890', '2********0', '22345 67890'],
        'outer-six-ASCII' => [" \t\n\r\v\fk 22345 67890\f\v\r\n\t ", '2234567890', '2********0', '22345 67890'],
        'leading-zero-body' => ['1000000006', '1000000006', '1********6', '10000 00006'],
        'all-zero-body' => ['20000 00000', '2000000000', '2********0', '20000 00000'],
    ];

    public const INVALID_FORMAT = [
        '', ' ', "\t\n\r\v\f", 'K', 'k', 'KK2234567890', '2234567890KK', 'K2234567890K',
        '2K234567890', '22345k67890', 'K K2234567890', 'k2234567890 k',
        'GB2234567890', 'UK2234567890', 'UTR2234567890', 'UTR:2234567890',
        '+2234567890', '-2234567890', '22345-67890', '22345.67890', '22345/67890',
        '223456789O', 'O234567890', 'X2234567890', '2234567890X', '2e34567890',
        '２２３４５６７８９０', '٢٢٣٤٥٦٧٨٩٠', 'Ｋ2234567890', 'K2234567890',
        "\x002234567890", "2234567890\x00", "22345\t67890", "22345\n67890", "22345\r67890",
        "22345\v67890", "22345\f67890", "K\t2234567890", "2234567890\tK",
        "\xc2\xa02234567890", "2234567890\xc2\xa0", "22345\xc2\xa067890", "22345\xe2\x80\x8367890",
        "2234567890\x1c", "22345\x7f67890", 'K1232234567890K', '123223456789X0',
    ];

    public const INVALID_LENGTH = [
        '1', '22', '223456789', '22345678901', '223456789012', '22345678901234',
        'K223456789', '223456789K', 'K22345678901', '22345678901K', '000000000',
        '00000000000', '22345 6789', '22345 678901',
    ];

    /** Real UX envelope, unsupported here until exact component semantics are established. */
    public const UNSUPPORTED_LONG = [
        '1232234567890', '2234567890123', '0000000000000',
        'K1232234567890', '1232234567890K', 'k2234567890123', '2234567890123k',
        '123 22345 67890', 'k 123 22345 67890', '22345 67890 123 k',
    ];

    public const INVALID_CHECKSUM = [
        '1234567890', '0234567890', '3234567890', '2955839661', '4282497350',
        '0000000000', '1000000000', '2000000006', '2000000005', '9000000030',
        '2345678902', 'K1234567890', '1234567890k',
    ];

    public static function invalid(): array
    {
        $rows = [];
        foreach ([
            [self::INVALID_FORMAT, GenericInvalidReason::InvalidFormat],
            [self::INVALID_LENGTH, GenericInvalidReason::InvalidLength],
            [self::UNSUPPORTED_LONG, GenericInvalidReason::UnsupportedIdentifierClass],
            [self::INVALID_CHECKSUM, GenericInvalidReason::InvalidChecksum],
        ] as [$inputs, $reason]) {
            foreach ($inputs as $input) {
                $rows[$reason->name.'-'.count($rows)] = [$input, $reason];
            }
        }

        return $rows;
    }

    /** Independent expanded equation; shares no production checksum code or table. */
    public static function sum(string $body): int
    {
        return 6 * (int) $body[0] + 7 * (int) $body[1] + 8 * (int) $body[2]
            + 9 * (int) $body[3] + 10 * (int) $body[4] + 5 * (int) $body[5]
            + 4 * (int) $body[6] + 3 * (int) $body[7] + 2 * (int) $body[8];
    }

    public static function control(string $body): string
    {
        return match (self::sum($body) % 11) {
            0, 9 => '2',
            1, 10 => '1',
            2 => '9',
            3 => '8',
            4 => '7',
            5 => '6',
            6 => '5',
            7 => '4',
            8 => '3',
        };
    }
}
