<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use InvalidArgumentException;

/** @internal ISAN-IA Check Characters Calculation v2.0, pp.4–7; global.isan, global.visan. */
final class IsanChecksum
{
    public static function checkDigit(#[\SensitiveParameter] string $body): string
    {
        if (preg_match('/\A(?:[0-9A-F]{16}|[0-9A-F]{24})\z/D', $body) !== 1) {
            throw new InvalidArgumentException('ISAN control construction requires sixteen or twenty-four uppercase hexadecimal digits.');
        }

        $product = 36;
        for ($position = 0, $length = strlen($body); $position < $length; $position++) {
            $code = ord($body[$position]);
            $digit = $code >= 65 ? $code - 55 : $code - 48;
            $sum = ($product + $digit) % 36;
            $product = (($sum === 0 ? 36 : $sum) * 2) % 37;
        }

        return '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ'[(37 - $product) % 36];
    }

    public static function isValid(#[\SensitiveParameter] string $value, #[\SensitiveParameter] bool $version = false): bool
    {
        $pattern = $version ? '/\A[0-9A-F]{16}[0-9A-Z][0-9A-F]{8}[0-9A-Z]\z/D' : '/\A[0-9A-F]{16}[0-9A-Z]\z/D';

        return preg_match($pattern, $value) === 1
            && self::checkDigit(substr($value, 0, 16)) === $value[16]
            && (! $version || self::checkDigit(substr($value, 0, 16).substr($value, 17, 8)) === $value[25]);
    }
}
