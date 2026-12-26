<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AR\Internal;

use InvalidArgumentException;
use Stdnum\Algorithm\Weighted;

/** @internal BCRA CBU block controls; never Luhn or the CLABE control. */
final class CbuChecksum
{
    public static function checkDigit(#[\SensitiveParameter] string $body): int
    {
        if (preg_match('/\A(?:[0-9]{7}|[0-9]{13})\z/D', $body) !== 1) {
            throw new InvalidArgumentException('CBU control construction requires seven or thirteen ASCII decimal data digits.');
        }

        // BCRA's repeating 9713 is aligned from the right: the rightmost
        // body digit always has weight 3, then 1, 7, 9 moving left.
        $weights = strlen($body) === 7
            ? [7, 1, 3, 9, 7, 1, 3]
            : [3, 9, 7, 1, 3, 9, 7, 1, 3, 9, 7, 1, 3];

        return (10 - Weighted::sum($body, $weights) % 10) % 10;
    }
}
