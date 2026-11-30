<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use InvalidArgumentException;
use Stdnum\Algorithm\Luhn;

/** @internal ISO 6166 MOD10 Double-Add-Double over the expanded decimal sequence. */
final class IsinChecksum
{
    public static function isValid(#[\SensitiveParameter] string $value): bool
    {
        return preg_match('/\A[A-Z]{2}[A-Z0-9]{9}[0-9]\z/D', $value) === 1
            && Luhn::isValid(self::expand($value));
    }

    public static function checkDigit(#[\SensitiveParameter] string $body): int
    {
        if (preg_match('/\A[A-Z]{2}[A-Z0-9]{9}\z/D', $body) !== 1) {
            throw new InvalidArgumentException('ISIN control construction requires an eleven-character ASCII body.');
        }

        return Luhn::checkDigit(self::expand($body));
    }

    private static function expand(#[\SensitiveParameter] string $value): string
    {
        $digits = '';
        foreach (str_split($value) as $character) {
            // Each decimal digit of a letter's value is a distinct Luhn position.
            $digits .= $character >= 'A' ? (string) (ord($character) - 55) : $character;
        }

        return $digits;
    }
}
