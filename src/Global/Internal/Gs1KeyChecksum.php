<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use InvalidArgumentException;
use Stdnum\Algorithm\Weighted;

/** @internal GS1 General Specifications 26.0, section 7.9.1/table 7-8: GLN and SSCC controls. */
final class Gs1KeyChecksum
{
    public static function checkDigit(#[\SensitiveParameter] string $body): int
    {
        if (! in_array(strlen($body), [12, 17], true) || preg_match('/\A[0-9]+\z/D', $body) !== 1) {
            throw new InvalidArgumentException('GS1 key control construction requires a 12 or 17-digit ASCII body.');
        }

        $weights = strlen($body) === 12
            ? [1, 3, 1, 3, 1, 3, 1, 3, 1, 3, 1, 3]
            : [3, 1, 3, 1, 3, 1, 3, 1, 3, 1, 3, 1, 3, 1, 3, 1, 3];

        return (10 - Weighted::sum($body, $weights) % 10) % 10;
    }

    public static function isValid(#[\SensitiveParameter] string $value): bool
    {
        return in_array(strlen($value), [13, 18], true)
            && preg_match('/\A[0-9]+\z/D', $value) === 1
            && self::checkDigit(substr($value, 0, -1)) === (int) substr($value, -1);
    }
}
