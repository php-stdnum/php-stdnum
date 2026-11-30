<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AU\Internal;

use Stdnum\Algorithm\Weighted;

/** @internal Direct positional arithmetic; applicability limits are in au.tfn. */
final class TfnChecksum
{
    private const WEIGHTS = [1, 4, 3, 7, 5, 8, 6, 9, 10];

    /** The already-checked eight- or nine-digit width is never padded or truncated. */
    public static function passes(#[\SensitiveParameter] string $value): bool
    {
        return Weighted::sum($value, array_slice(self::WEIGHTS, 0, strlen($value))) % 11 === 0;
    }

    /** Eight body digits: final weight ten is minus one modulo eleven. */
    public static function checkDigit(#[\SensitiveParameter] string $body): ?int
    {
        $candidate = Weighted::sum($body, array_slice(self::WEIGHTS, 0, 8)) % 11;

        return $candidate === 10 ? null : $candidate;
    }
}
