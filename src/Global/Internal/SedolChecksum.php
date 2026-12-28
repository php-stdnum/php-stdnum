<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use InvalidArgumentException;

/** @internal LSEG v8.9 sections 9.3–9.4; the control completes the sum to MOD10. */
final class SedolChecksum
{
    public static function checkDigit(#[\SensitiveParameter] string $body): int
    {
        if (preg_match('/\A(?:[0-9]{6}|[B-DF-HJ-NP-TV-Z][0-9B-DF-HJ-NP-TV-Z]{5})\z/D', $body) !== 1) {
            throw new InvalidArgumentException('SEDOL control construction requires a six-character modern or legacy numeric ASCII body.');
        }

        $sum = 0;
        foreach ([1, 3, 1, 7, 3, 9] as $position => $weight) {
            $character = $body[$position];
            $value = $character >= 'B' ? ord($character) - 55 : (int) $character;
            $sum += $value * $weight;
        }

        return (10 - $sum % 10) % 10;
    }
}
