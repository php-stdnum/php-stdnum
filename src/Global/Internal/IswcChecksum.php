<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use InvalidArgumentException;

/** @internal CORROBORATED weighted control, not Luhn or GS1; see global.iswc. */
final class IswcChecksum
{
    public static function checkDigit(#[\SensitiveParameter] string $body): string
    {
        if (preg_match('/\A[0-9]{9}\z/D', $body) !== 1) {
            throw new InvalidArgumentException('ISWC control construction requires nine ASCII work digits.');
        }
        $sum = 1;
        for ($position = 0; $position < 9; $position++) {
            $sum += (int) $body[$position] * ($position + 1);
        }

        return (string) ((10 - $sum % 10) % 10);
    }

    public static function isValid(#[\SensitiveParameter] string $value): bool
    {
        return preg_match('/\AT[0-9]{10}\z/D', $value) === 1
            && self::checkDigit(substr($value, 1, 9)) === $value[10];
    }
}
