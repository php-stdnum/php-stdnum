<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

/** @internal IFPI Bulletin 2015/01 revision 3 and October 2026 agency-code policy. */
final class IsrcPrefixes
{
    /** The caller supplies canonical grammar. Membership is never full allocation proof. */
    public static function isValid(#[\SensitiveParameter] string $value): bool
    {
        $agency = substr($value, 0, 2);

        return IsrcAgencyCodes::contains($agency)
            && ! in_array(substr($value, 0, 5), ['USS1Z', 'JMK40'], true)
            && ($agency !== 'TC' || (int) substr($value, 5, 2) < 26);
    }
}
