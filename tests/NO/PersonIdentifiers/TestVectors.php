<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\NO\PersonIdentifiers;

/** Independent equations and source-derived data frozen before native logic. */
final class TestVectors
{
    public static function rows(): array
    {
        return json_decode(file_get_contents(__DIR__.'/vectors.json'), true, flags: JSON_THROW_ON_ERROR)['rows'];
    }

    public static function nativeRows(): array
    {
        $rows = [];
        foreach (self::rows() as $label => $row) {
            $rows[$label] = [$row];
        }

        return $rows;
    }

    /** Expanded arithmetic independently expresses the published positions. */
    public static function sum1(string $body): int
    {
        return 3 * (int) $body[0] + 7 * (int) $body[1] + 6 * (int) $body[2]
            + (int) $body[3] + 8 * (int) $body[4] + 9 * (int) $body[5]
            + 4 * (int) $body[6] + 5 * (int) $body[7] + 2 * (int) $body[8];
    }

    public static function sum2(string $firstTen): int
    {
        return 5 * (int) $firstTen[0] + 4 * (int) $firstTen[1] + 3 * (int) $firstTen[2]
            + 2 * (int) $firstTen[3] + 7 * (int) $firstTen[4] + 6 * (int) $firstTen[5]
            + 5 * (int) $firstTen[6] + 4 * (int) $firstTen[7] + 3 * (int) $firstTen[8]
            + 2 * (int) $firstTen[9];
    }

    public static function invalidLexical(): array
    {
        return [
            '', ' ', "\t", '010100 00110', '010100-00110', '010100.00110',
            '010100/00110', 'NO01010000110', '+01010000110', 'O1010000110',
            '０１０１００００１１０', '٠١٠١٠٠٠٠١١٠',
            "01010000110\0", "\00101010000110", "010100\n00110",
            "010100\t00110", "\xc2\xa001010000110", "01010000110\xc2\xa0",
            ' 01010000110', '01010000110 ', "01010000110\n", "\t41010000023",
        ];
    }
}
