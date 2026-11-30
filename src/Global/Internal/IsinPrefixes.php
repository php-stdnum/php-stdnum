<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Iso;

/** @internal ISIN-specific prefix policy, not national allocation or instrument geography. */
final class IsinPrefixes
{
    // ANNA January 2024: five former national codes retained without dating input.
    // Current retention for every tuple is UNSOURCED; see global.isin.
    private const array HISTORICAL = ['AN', 'CS', 'NQ', 'YU', 'ZR'];

    // ANNA Guidelines v26, June 2026; published prefix list and member NNA table.
    // QZ names UPI, a different identifier. No arbitrary X-prefix wildcard applies.
    private const array SPECIAL = ['EU', 'EZ', 'XA', 'XB', 'XC', 'XD', 'XK', 'XS', 'XT'];

    public static function accepts(#[\SensitiveParameter] string $prefix): bool
    {
        $iso = Iso::tryFrom($prefix);

        return $iso?->isOfficiallyAssigned()
            || in_array($prefix, self::HISTORICAL, true)
            || in_array($prefix, self::SPECIAL, true);
    }
}
