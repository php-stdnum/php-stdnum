<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\MX\Internal;

use InvalidArgumentException;
use Stdnum\Algorithm\Weighted;

/** @internal Banxico Circular 12/2018 Annex 4 CLABE control construction. */
final class ClabeChecksum
{
    public static function checkDigit(#[\SensitiveParameter] string $body): int
    {
        if (preg_match('/\A[0-9]{17}\z/D', $body) !== 1) {
            throw new InvalidArgumentException('CLABE control construction requires seventeen ASCII decimal data digits.');
        }

        // Reducing each product modulo ten before addition gives the same final
        // residue as reducing this sum. Every product is at most 9 * 7.
        return (10 - Weighted::sum($body, [3, 7, 1, 3, 7, 1, 3, 7, 1, 3, 7, 1, 3, 7, 1, 3, 7]) % 10) % 10;
    }
}
