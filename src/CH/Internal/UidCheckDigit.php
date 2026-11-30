<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CH\Internal;

use Stdnum\Algorithm\Weighted;

/** @internal eCH's historical UID equation, repeated by Swissdec KLE 2.0. */
final class UidCheckDigit
{
    private const array WEIGHTS = [5, 4, 3, 2, 7, 6, 5, 4];

    /** Eight body digits; null means the required decimal control does not exist. */
    public static function calculate(#[\SensitiveParameter] string $body): ?int
    {
        $remainder = Weighted::sum($body, self::WEIGHTS) % 11;

        return match ($remainder) {
            0 => 0,
            1 => null,
            default => 11 - $remainder,
        };
    }
}
