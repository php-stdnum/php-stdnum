<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use InvalidArgumentException;

/** @internal ISO 6346 Annex A: corrected B–F values; historical normative text and current BIC corroboration. */
final class Iso6346Checksum
{
    private const array LETTER_VALUES = [
        'A' => 10, 'B' => 12, 'C' => 13, 'D' => 14, 'E' => 15, 'F' => 16,
        'G' => 17, 'H' => 18, 'I' => 19, 'J' => 20, 'K' => 21, 'L' => 23,
        'M' => 24, 'N' => 25, 'O' => 26, 'P' => 27, 'Q' => 28, 'R' => 29,
        'S' => 30, 'T' => 31, 'U' => 32, 'V' => 34, 'W' => 35, 'X' => 36,
        'Y' => 37, 'Z' => 38,
    ];

    public static function checkDigit(#[\SensitiveParameter] string $body): int
    {
        if (preg_match('/\A[A-Z]{3}[UJZ][0-9]{6}\z/D', $body) !== 1) {
            throw new InvalidArgumentException('Container control construction requires an ISO 6346 ten-character ASCII body.');
        }

        $sum = 0;
        for ($position = 0; $position < 10; $position++) {
            $value = $position < 4 ? self::LETTER_VALUES[$body[$position]] : (int) $body[$position];
            $sum += $value * (1 << $position);
        }

        // Annex A maps both remainder 0 and remainder 10 to decimal check digit 0.
        // Avoiding remainder 10 during allocation is a recommendation, not invalidity.
        return ($sum % 11) % 10;
    }

    public static function isValid(#[\SensitiveParameter] string $value): bool
    {
        return preg_match('/\A[A-Z]{3}[UJZ][0-9]{7}\z/D', $value) === 1
            && self::checkDigit(substr($value, 0, 10)) === (int) $value[10];
    }
}
