<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\US\Internal;

/**
 * IRS ITIN component domains: IRM 21.2.4.3.30 and Pub 4164 Table 13-16.
 *
 * @internal
 */
final class ItinStructure
{
    /** @var non-empty-list<int> */
    public const GROUPS = [
        50, 51, 52, 53, 54, 55, 56, 57, 58, 59, 60, 61, 62, 63, 64, 65,
        70, 71, 72, 73, 74, 75, 76, 77, 78, 79, 80, 81, 82, 83, 84, 85, 86, 87, 88,
        90, 91, 92, 94, 95, 96, 97, 98, 99,
    ];

    /** The caller has already established exactly nine ASCII digits. */
    public static function isValid(#[\SensitiveParameter] string $value): bool
    {
        return $value[0] === '9'
            && in_array((int) substr($value, 3, 2), self::GROUPS, true);
    }
}
