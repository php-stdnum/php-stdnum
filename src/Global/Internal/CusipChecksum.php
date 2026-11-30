<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use InvalidArgumentException;

/** @internal CGS character values and Double-Add-Double, including qualified PPN-compatible symbols. */
final class CusipChecksum
{
    public static function checkDigit(#[\SensitiveParameter] string $body): int
    {
        if (preg_match('/\A[A-Z0-9]{5}[A-Z0-9*@#]{3}\z/D', $body) !== 1) {
            throw new InvalidArgumentException('CUSIP control construction requires an eight-character qualified uppercase ASCII body.');
        }

        $sum = 0;
        for ($position = 0; $position < 8; $position++) {
            $character = $body[$position];
            $value = match ($character) {
                '*' => 36,
                '@' => 37,
                '#' => 38,
                default => $character >= 'A' ? ord($character) - 55 : (int) $character,
            };
            $product = $value * ($position % 2 === 0 ? 1 : 2);
            $sum += intdiv($product, 10) + $product % 10;
        }

        return (10 - $sum % 10) % 10;
    }
}
