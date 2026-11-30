<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NO\Internal;

/** @internal Numeric calendar projection only; no holder birth date is derived. */
final class PersonalNumberComponents
{
    /**
     * Skatteetaten's structural validator projects YY onto 2000+YY, including
     * leap YY00, without inferring a birth century from the individual series.
     * The supplied day/month can be administrative. No future-date check applies.
     * Test-only month+80 encoding is outside these ordinary native domains.
     */
    public static function isValid(#[\SensitiveParameter] string $value, #[\SensitiveParameter] bool $dNumber): bool
    {
        $day = (int) substr($value, 0, 2) - ($dNumber ? 40 : 0);
        $month = (int) substr($value, 2, 2);
        $projectedYear = 2000 + (int) substr($value, 4, 2);

        return checkdate($month, $day, $projectedYear);
    }
}
