<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use InvalidArgumentException;

/** @internal GS1 General Specifications 26.0, section 7.9.1, table 7-8. */
final class GtinChecksum
{
    public static function checkDigit(#[\SensitiveParameter] string $body): int
    {
        if (! in_array(strlen($body), [7, 11, 12, 13], true) || preg_match('/\A[0-9]+\z/D', $body) !== 1) {
            throw new InvalidArgumentException('GS1 GTIN control construction requires a 7, 11, 12 or 13-digit ASCII body.');
        }

        $sum = 0;
        $weight = 3;
        for ($position = strlen($body) - 1; $position >= 0; $position--) {
            $sum += (int) $body[$position] * $weight;
            $weight = 4 - $weight;
        }

        return (10 - $sum % 10) % 10;
    }

    public static function isValid(#[\SensitiveParameter] string $value): bool
    {
        return in_array(strlen($value), [8, 12, 13, 14], true)
            && preg_match('/\A[0-9]+\z/D', $value) === 1
            && self::checkDigit(substr($value, 0, -1)) === (int) substr($value, -1);
    }
}
