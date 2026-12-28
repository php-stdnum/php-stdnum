<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NO\Internal;

use Stdnum\Algorithm\Weighted;

/** @internal Brreg's explicit first-position table, not its directional typo. */
final class OrganisationCheckDigit
{
    private const array WEIGHTS = [3, 2, 7, 6, 5, 4, 3, 2];

    /** Eight-digit body; null means the residue requires an unusable check 10. */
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
