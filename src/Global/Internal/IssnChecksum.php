<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use InvalidArgumentException;

/** @internal ISSN Manual, December 2024 edition, November 2026 compilation, section 2.2.2. */
final class IssnChecksum
{
    public static function checkDigit(#[\SensitiveParameter] string $body): string
    {
        if (preg_match('/\A[0-9]{7}\z/D', $body) !== 1) {
            throw new InvalidArgumentException('ISSN control construction requires seven ASCII body digits.');
        }

        $sum = 0;
        for ($position = 0; $position < 7; $position++) {
            $sum += (int) $body[$position] * (8 - $position);
        }
        $control = (11 - $sum % 11) % 11;

        return $control === 10 ? 'X' : (string) $control;
    }

    public static function isValid(#[\SensitiveParameter] string $value): bool
    {
        return preg_match('/\A[0-9]{7}[0-9X]\z/D', $value) === 1
            && self::checkDigit(substr($value, 0, 7)) === $value[7];
    }
}
