<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\DE\Internal;

use Stdnum\Algorithm\Weighted;

/** @internal ELSTER 2 September 2026 §§6–7. The caller supplies a qualified federal spelling. */
final class SteuernummerControl
{
    /** An unlisted procedure returns null. An unissuable mod-11 result remains 10. */
    public static function expected(#[\SensitiveParameter] string $number): ?int
    {
        $prefix = substr($number, 0, 2);
        if ($prefix === '11') {
            return self::berlin($number);
        }
        if ($prefix === '27') {
            // Rheinland-Pfalz calls this the modified 11 method, but the complement uses ten.
            $sum = 0;
            $officeAndBody = substr($number, 2);
            foreach ([1, 2, 0, 1, 2, 1, 2, 1, 2, 1] as $i => $factor) {
                $product = (int) $officeAndBody[$i] * $factor;
                $sum += intdiv($product, 10) + $product % 10;
            }

            return (10 - $sum % 10) % 10;
        }
        if (in_array($prefix, ['21', '26', '28'], true)) {
            return self::twoMethod($number);
        }
        if ($number[0] === '5') {
            return Weighted::sum($number, [0, 3, 2, 1, 0, 7, 6, 5, 4, 3, 2, 1]) % 11;
        }
        // Start each sum at the first contributing digit of the federal representation.
        $sum = match (true) {
            $prefix === '22', $prefix === '24' => Weighted::sum(substr($number, 2), [4, 3, 0, 2, 7, 6, 5, 4, 3, 2]),
            $prefix === '23' => self::berlinBSum($number),
            $prefix === '10', in_array($number[0], ['3', '4', '9'], true) => Weighted::sum(substr($number, 1), [5, 4, 3, 0, 2, 7, 6, 5, 4, 3, 2]),
            default => null,
        };

        return $sum === null ? null : (11 - $sum % 11) % 11;
    }

    private static function twoMethod(#[\SensitiveParameter] string $number): int
    {
        // Table 6.5.1 omits the first two office digits and the format zero.
        $digits = substr($number, 2, 2).substr($number, 5, 7);
        $sum = 0;
        for ($i = 0; $i < 9; $i++) {
            $power = 9 - $i;
            $product = (((int) $digits[$i] + $power) % 10) * (2 ** $power);
            // Repeated decimal digit sum (digital root), including its zero case.
            $sum += $product === 0 ? 0 : 1 + ($product - 1) % 9;
        }

        return (10 - $sum % 10) % 10;
    }

    private static function berlin(#[\SensitiveParameter] string $number): ?int
    {
        $district = (int) substr($number, 5, 3);
        $methodB = match (substr($number, 0, 4)) {
            '1113', '1114', '1117', '1120', '1121', '1123', '1124', '1125' => $district >= 201 && $district <= 693,
            '1116' => ($district >= 1 && $district <= 29)
                || ($district >= 201 && $district <= 693)
                || ($district >= 875 && $district <= 899),
            '1119' => ($district >= 201 && $district <= 639) || $district === 680 || $district === 684,
            '1127', '1129', '1130' => false,
            '1115', '1118', '1131', '1132', '1133', '1134', '1135', '1136', '1137', '1138',
            '1194', '1195', '1196', '1197', '1198' => true,
            default => null,
        };
        if ($methodB === null) {
            return null;
        }
        $sum = $methodB ? self::berlinBSum($number) : Weighted::sum(substr($number, 5), [7, 6, 5, 8, 4, 3, 2]);

        return (11 - $sum % 11) % 11;
    }

    /** Berlin-B and Niedersachsen share the same weights. */
    private static function berlinBSum(#[\SensitiveParameter] string $number): int
    {
        return Weighted::sum(substr($number, 2), [2, 9, 0, 8, 7, 6, 5, 4, 3, 2]);
    }
}
