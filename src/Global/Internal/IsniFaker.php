<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Support\Random;

/** @internal Bounded structural construction; no reserved or unassigned domain. */
final class IsniFaker
{
    public static function build(#[\SensitiveParameter] Random $random): string
    {
        $body = '';
        for ($position = 0; $position < 15; $position++) {
            $body .= (string) $random->nextInt(0, 9);
        }

        return $body.IsniChecksum::checkDigit($body);
    }
}
