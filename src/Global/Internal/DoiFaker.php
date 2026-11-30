<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Support\Random;

/** @internal Local lexical specimens, never an issuing or allocation operation. */
final class DoiFaker
{
    public static function build(#[\SensitiveParameter] Random $random): string
    {
        $value = '10.1000/stdnum.';
        for ($position = 0; $position < 16; $position++) {
            $value .= '0123456789abcdef'[$random->nextInt(0, 15)];
        }

        return $value;
    }
}
