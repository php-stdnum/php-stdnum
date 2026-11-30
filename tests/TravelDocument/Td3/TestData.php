<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\TravelDocument\Td3;

/**
 * Source-first test arithmetic, independent of the native TD3 component.
 *
 * ICAO Doc 9303 eighth edition, Part 3 §4.9 and Appendix A examples 1–3;
 * Part 4 §4.2.4 and Appendix B Figure B-1. Only fictional specimens and
 * synthetic alterations of those specimens are used here.
 */
final class TestData
{
    public const string UPPER = 'PPUTOERIKSSON<<ANNA<MARIA<<<<<<<<<<<<<<<<<<<';

    public const string LOWER = 'L898902C36UTO7408122F3404159ZE184226B<<<<<16';

    public static function digit(string $field): string
    {
        $values = array_flip(str_split('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ'));
        $values['<'] = 0;
        $digits = array_map(static fn (string $char): int => $values[$char], str_split($field));
        $weighted = array_map(static fn (int $value, int $index): int => $value * [7, 3, 1][$index % 3], $digits, array_keys($digits));

        return (string) (array_sum($weighted) % 10);
    }

    public static function composite(string $lower): string
    {
        $positions = array_merge(range(1, 10), range(14, 20), range(22, 43));

        return self::digit(implode('', array_map(static fn (int $position): string => $lower[$position - 1], $positions)));
    }

    public static function lower(
        string $number = 'L898902C3',
        string $nationality = 'UTO',
        string $birth = '740812',
        string $sex = 'F',
        string $expiry = '340415',
        string $optional = 'ZE184226B<<<<<',
        ?string $optionalDigit = null,
    ): string {
        $lower = $number.self::digit($number).$nationality.$birth.self::digit($birth).$sex.$expiry.self::digit($expiry).$optional.($optionalDigit ?? self::digit($optional));

        return $lower.self::composite($lower);
    }

    public static function repairComposite(string $lower): string
    {
        return substr_replace($lower, self::composite($lower), 43, 1);
    }
}
