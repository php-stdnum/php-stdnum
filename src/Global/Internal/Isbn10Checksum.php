<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use InvalidArgumentException;

/** @internal Historical ISBN-10 MOD11, National Library of Canada ISBN Users Manual 1984, pages 7–8. */
final class Isbn10Checksum
{
    public static function checkDigit(#[\SensitiveParameter] string $body): string
    {
        if (preg_match('/\A[0-9]{9}\z/D', $body) !== 1) {
            throw new InvalidArgumentException('ISBN-10 control construction requires nine ASCII body digits.');
        }

        $sum = 0;
        for ($position = 0; $position < 9; $position++) {
            $sum += (int) $body[$position] * (10 - $position);
        }
        $control = (11 - $sum % 11) % 11;

        return $control === 10 ? 'X' : (string) $control;
    }

    public static function isValid(#[\SensitiveParameter] string $value): bool
    {
        return preg_match('/\A[0-9]{9}[0-9X]\z/D', $value) === 1
            && self::checkDigit(substr($value, 0, 9)) === $value[9];
    }
}
