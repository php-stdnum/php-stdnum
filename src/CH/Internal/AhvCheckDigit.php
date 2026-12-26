<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CH\Internal;

use Stdnum\Algorithm\Weighted;

/** @internal BSV WL VA/IK Annex 7 EAN-13 check over twelve digits. */
final class AhvCheckDigit
{
    private const array WEIGHTS = [1, 3, 1, 3, 1, 3, 1, 3, 1, 3, 1, 3];

    /** The caller has established the twelve-digit body. */
    public static function calculate(#[\SensitiveParameter] string $body): int
    {
        return (10 - Weighted::sum($body, self::WEIGHTS) % 10) % 10;
    }
}
