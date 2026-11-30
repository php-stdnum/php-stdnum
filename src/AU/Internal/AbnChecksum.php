<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AU\Internal;

use Stdnum\Algorithm\Weighted;

/** @internal ABR's eleven-digit ABN verification equation (docs/reference/au.md#au-abn-provenance). */
final class AbnChecksum
{
    private const WEIGHTS = [10, 1, 3, 5, 7, 9, 11, 13, 15, 17, 19];

    /** The caller has checked the eleven ASCII digits. */
    public static function passes(#[\SensitiveParameter] string $value): bool
    {
        // Subtracting the first position's weight is exactly the issuer's
        // first-digit decrement, including when that digit is zero.
        return (Weighted::sum($value, self::WEIGHTS) - 10) % 89 === 0;
    }
}
