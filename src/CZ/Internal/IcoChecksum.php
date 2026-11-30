<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CZ\Internal;

use Stdnum\Algorithm\Weighted;

/** @internal Ordinary ROS ADDO control; callers supply a seven-digit ASCII body. */
final class IcoChecksum
{
    public static function digit(#[\SensitiveParameter] string $body): string
    {
        $remainder = Weighted::sum($body, [8, 7, 6, 5, 4, 3, 2]) % 11;

        return (string) ((11 - $remainder) % 10);
    }
}
