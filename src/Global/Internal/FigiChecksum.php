<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use InvalidArgumentException;

/** @internal OMG FIGI 1.3 section 6.1.2: double character values before summing decimal digits. */
final class FigiChecksum
{
    public static function checkDigit(#[\SensitiveParameter] string $body): int
    {
        if (preg_match('/\A[B-DF-HJ-NP-TV-Z]{2}G[0-9B-DF-HJ-NP-TV-Z]{8}\z/D', $body) !== 1
            || in_array(substr($body, 0, 2), ['BS', 'BM', 'GG', 'GB', 'GH', 'KY', 'VG'], true)) {
            throw new InvalidArgumentException('FIGI control construction requires an eleven-character permitted uppercase ASCII body.');
        }

        $sum = 0;
        for ($position = 0; $position < 11; $position++) {
            $character = $body[$position];
            $value = $character >= 'B' ? ord($character) - 55 : (int) $character;
            $product = $value * ($position % 2 === 0 ? 1 : 2);
            $sum += intdiv($product, 10) + $product % 10;
        }

        return (10 - $sum % 10) % 10;
    }
}
