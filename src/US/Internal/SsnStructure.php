<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\US\Internal;

/**
 * SSA component domains, with no geographical or highest-group inference.
 *
 * @internal
 */
final class SsnStructure
{
    /** The caller has already established exactly nine ASCII digits. */
    public static function isValid(#[\SensitiveParameter] string $value): bool
    {
        $area = (int) substr($value, 0, 3);

        return $area > 0 && $area !== 666 && $area < 900
            && substr($value, 3, 2) !== '00'
            && substr($value, 5, 4) !== '0000';
    }
}
