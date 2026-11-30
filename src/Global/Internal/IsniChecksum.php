<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use InvalidArgumentException;

/** @internal ISO 27729:2024 Annex A, ISO/IEC 7064 MOD 11-2; see global.isni. */
final class IsniChecksum
{
    public static function checkDigit(#[\SensitiveParameter] string $body): string
    {
        if (preg_match('/\A[0-9]{15}\z/D', $body) !== 1) {
            throw new InvalidArgumentException('ISNI control construction requires fifteen ASCII decimal digits.');
        }
        $remainder = 0;
        for ($position = 0; $position < 15; $position++) {
            $remainder = (($remainder + (int) $body[$position]) * 2) % 11;
        }
        $control = (12 - $remainder) % 11;

        return $control === 10 ? 'X' : (string) $control;
    }

    public static function isValid(#[\SensitiveParameter] string $value): bool
    {
        return preg_match('/\A[0-9]{15}[0-9X]\z/D', $value) === 1
            && self::checkDigit(substr($value, 0, 15)) === $value[15];
    }
}
