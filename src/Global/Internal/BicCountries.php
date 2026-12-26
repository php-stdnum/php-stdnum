<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Iso;

/** @internal Country-component policy, not BIC allocation evidence. See global.bic. */
final class BicCountries
{
    /**
     * Former ISO code identities: DNB's DIN ISO 3166-3 table, 2020-01-28, p. 8.
     * Retaining this whole finite set for BIC syntax is deliberate broad policy:
     * SWIFT's 2026 registration procedures require consultation on country changes,
     * without publishing a complete retained-code inventory. No status is inferred.
     */
    private const array FORMER = [
        'AN', 'BU', 'CS', 'CT', 'DD', 'DY', 'FQ', 'FX', 'HV', 'JT', 'MI', 'NH', 'NQ',
        'NT', 'PC', 'PU', 'PZ', 'RH', 'SU', 'TP', 'VD', 'WK', 'YD', 'YU', 'ZR',
    ];

    public static function accepts(#[\SensitiveParameter] string $country): bool
    {
        $iso = Iso::tryFrom($country);

        return $iso?->isOfficiallyAssigned()
            || $country === 'XK' // SWIFT's published Kosovo component usage.
            || in_array($country, self::FORMER, true);
    }
}
