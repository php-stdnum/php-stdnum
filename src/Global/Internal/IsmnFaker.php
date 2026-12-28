<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Support\Random;

/** @internal Four-digit registrant-shaped sampling; fixed 3 is policy, never allocation. */
final class IsmnFaker
{
    public static function build(#[\SensitiveParameter] Random $rng): string
    {
        $body = '97903';
        for ($position = 0; $position < 7; $position++) {
            $body .= (string) $rng->nextInt(0, 9);
        }

        return $body.GtinChecksum::checkDigit($body);
    }
}
