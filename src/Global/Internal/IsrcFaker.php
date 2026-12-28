<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Support\Random;

/** @internal No assignment rights implied; USAAA and 20 are library sampling policy. */
final class IsrcFaker
{
    public static function build(#[\SensitiveParameter] Random $random): string
    {
        return 'USAAA20'.str_pad((string) $random->nextInt(0, 99999), 5, '0', STR_PAD_LEFT);
    }
}
