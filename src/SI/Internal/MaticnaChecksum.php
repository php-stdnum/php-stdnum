<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SI\Internal;

use Stdnum\Algorithm\Weighted;

/** @internal Articles 10/11: a six-digit ASCII body; remainder 0 is not allocatable. */
final class MaticnaChecksum
{
    public static function digit(#[\SensitiveParameter] string $body): ?string
    {
        $remainder = Weighted::sum($body, [7, 6, 5, 4, 3, 2]) % 11;

        return match ($remainder) {
            0 => null,
            1 => '0',
            default => (string) (11 - $remainder),
        };
    }
}
