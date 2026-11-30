<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\AU\Tfn;

use Stdnum\GenericInvalidReason;

/**
 * Synthetic direct-positional MOD11 illustrations, frozen before production.
 * Eight-digit arithmetic is corroborated, not universal historical issuance proof.
 * No specimen is queried or claimed unissued, reserved or attached to a holder.
 */
final class TestVectors
{
    /** Full input, eight-body sum, final control, complete weighted sum. */
    public const CHECKSUM = [
        'control-0' => ['100000060', 55, 0, 55],
        'control-1' => ['100000001', 1, 1, 11],
        'control-2' => ['100000052', 46, 2, 66],
        'control-3' => ['100000123', 25, 3, 55],
        'control-4' => ['100000044', 37, 4, 77],
        'control-5' => ['100000095', 82, 5, 132],
        'control-6' => ['100000036', 28, 6, 88],
        'control-7' => ['100000087', 73, 7, 143],
        'control-8' => ['100000028', 19, 8, 99],
        'control-9' => ['100000079', 64, 9, 154],
        'illustrative-positive' => ['123456782', 233, 2, 253],
        'leading-zero-nine' => ['000000019', 9, 9, 99],
        'nine-body-upper-endpoint' => ['999999992', 387, 2, 407],
    ];

    /** Directly weighted full eight-digit input and its literal sum. */
    public const HISTORICAL_WIDTH = [
        'direct-eight-asymmetric' => ['12345679', 242],
        'direct-eight-leading-zeros' => ['00000013', 33],
        'direct-eight-zero-control' => ['10002000', 11],
    ];

    /** Input, exact canonical width, first/last-only mask, native grouping. */
    public const PRESENTATION = [
        'nine-compact' => ['123456782', '123456782', '1*******2', '123 456 782'],
        'nine-three-three-three' => ['123 456 782', '123456782', '1*******2', '123 456 782'],
        'nine-outer-six-ASCII' => [" \t\n\r\v\f123 456 782\f\v\r\n\t ", '123456782', '1*******2', '123 456 782'],
        'nine-leading-zero-compact' => ['000000019', '000000019', '0*******9', '000 000 019'],
        'nine-leading-zero-grouped' => ['000 000 019', '000000019', '0*******9', '000 000 019'],
        'eight-compact' => ['12345679', '12345679', '1******9', '123 456 79'],
        'eight-three-three-two-policy' => ['123 456 79', '12345679', '1******9', '123 456 79'],
        'eight-outer-six-ASCII' => [" \t\n\r\v\f123 456 79\f\v\r\n\t ", '12345679', '1******9', '123 456 79'],
        'eight-leading-zero-compact' => ['00000013', '00000013', '0******3', '000 000 13'],
        'eight-leading-zero-grouped' => ['000 000 13', '00000013', '0******3', '000 000 13'],
        'eight-zero-control' => ['10002000', '10002000', '1******0', '100 020 00'],
    ];

    /** Actual administrative substitutes, not issued-TFN assertions. */
    public const PLACEHOLDERS = [
        '000000000', '111111111', '333333333', '444444444', '987654321',
        // Eight-zero absence sentinel is explicit library policy, not nine-code padding.
        '00000000',
    ];

    public const INVALID_FORMAT = [
        '', ' ', "\t\n\r\v\f", 'TFN123456782', 'AU123456782', 'AUS123456782',
        '123-456-782', '123.456.782', '123/456/782', '123,456,782',
        '123-456-79', '123.456.79', '123/456/79', '123  456 782',
        '123456 782', '123 456782', '12 345 6782', '1234 56 782',
        '123 45 679', '12 345 679', '123 456 7', '123 456 7820',
        '1 2 3 4 5 6 7 8 2', '+123456782', '-123456782', '123456782-',
        '12345678Z', '１２３４５６７８２', '١٢٣٤٥٦٧٨٢', '123–456–782',
        "123\t456\t782", "123\n456\n782", "123\r456\r782", "123\v456\v782", "123\f456\f782",
        "\0".'123456782', "123456782\0", "123\0".'456782', "123\x1c456782", "123456782\x7f",
        "\xc2\xa0123456782", "123456782\xc2\xa0", "123\xc2\xa0456\xc2\xa0782",
        "123\xe2\x80\x83456 782", "\xef\xbb\xbf123456782", '123456789RP0001',
    ];

    public const INVALID_LENGTH = ['0', '1', '123', '1234567', '1234567820', '0000000', '0000000000', '12345678901'];

    public const INVALID_CHECKSUM = [
        '123456780', '123456781', '123456783', '123456786',
        '12345678', '012345679', '000000013', '00000019', '000000001',
        '100000010', '999999999', '123 456 781', '123 456 78',
    ];

    public static function invalid(): array
    {
        $rows = [];
        $placeholders = self::PLACEHOLDERS;
        foreach (self::PLACEHOLDERS as $value) {
            $placeholders[] = substr($value, 0, 3).' '.substr($value, 3, 3).' '.substr($value, 6);
        }
        foreach ([
            [self::INVALID_FORMAT, GenericInvalidReason::InvalidFormat],
            [self::INVALID_LENGTH, GenericInvalidReason::InvalidLength],
            [$placeholders, GenericInvalidReason::InvalidComponent],
            [self::INVALID_CHECKSUM, GenericInvalidReason::InvalidChecksum],
        ] as [$inputs, $reason]) {
            foreach ($inputs as $input) {
                $rows[$reason->name.'-'.count($rows)] = [$input, $reason];
            }
        }

        return $rows;
    }

    /** Literal equation, independent of any shared algorithm or TFN production code. */
    public static function fullSum(string $value): int
    {
        $d = array_map('intval', str_split($value));
        $sum = $d[0] + 4 * $d[1] + 3 * $d[2] + 7 * $d[3]
            + 5 * $d[4] + 8 * $d[5] + 6 * $d[6] + 9 * $d[7];

        return strlen($value) === 9 ? $sum + 10 * $d[8] : $sum;
    }

    /** The mathematical candidate is 0..10; ten has no decimal representation. */
    public static function candidate(string $body): int
    {
        return self::fullSum($body) % 11;
    }

    /** Independently enumerate the decimal controls instead of applying an inverse. */
    public static function decimalControls(string $body): array
    {
        $controls = [];
        foreach (range(0, 9) as $control) {
            if (self::fullSum($body.(string) $control) % 11 === 0) {
                $controls[] = $control;
            }
        }

        return $controls;
    }
}
