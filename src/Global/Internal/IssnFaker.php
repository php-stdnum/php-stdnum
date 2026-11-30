<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Support\Random;

/** @internal Bounded structural sampling; first 0..8 is library policy, not an allocation range. */
final class IssnFaker
{
    public static function build(#[\SensitiveParameter] Random $rng): string
    {
        $body = (string) $rng->nextInt(0, 8);
        for ($position = 0; $position < 6; $position++) {
            $body .= (string) $rng->nextInt(0, 9);
        }

        return $body.IssnChecksum::checkDigit($body);
    }
}
