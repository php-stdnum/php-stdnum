<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\US\Internal;

use InvalidArgumentException;
use Stdnum\Algorithm\Weighted;

/** @internal ABA routing-field MOD10; never the MICR amount-verification rule. */
final class RtnChecksum
{
    public static function checkDigit(#[\SensitiveParameter] string $body): int
    {
        if (preg_match('/\A[0-9]{8}\z/D', $body) !== 1) {
            throw new InvalidArgumentException('ABA routing control construction requires eight ASCII decimal data digits.');
        }

        return (10 - Weighted::sum($body, [3, 7, 1, 3, 7, 1, 3, 7]) % 10) % 10;
    }
}
