<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use InvalidArgumentException;

/** @internal Revenue AIS BR7040 arithmetic; current IMO applicability is corroborated. */
final class ImoChecksum
{
    public static function checkDigit(#[\SensitiveParameter] string $body): int
    {
        if (preg_match('/\A[0-9]{6}\z/D', $body) !== 1) {
            throw new InvalidArgumentException('IMO ship control construction requires exactly six ASCII decimal body digits.');
        }

        $sum = 0;
        for ($position = 0; $position < 6; $position++) {
            $sum += (int) $body[$position] * (7 - $position);
        }

        return $sum % 10;
    }

    public static function isValid(#[\SensitiveParameter] string $value): bool
    {
        return preg_match('/\A[0-9]{7}\z/D', $value) === 1
            && self::checkDigit(substr($value, 0, 6)) === (int) $value[6];
    }
}
