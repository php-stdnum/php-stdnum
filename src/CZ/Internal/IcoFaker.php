<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CZ\Internal;

use Stdnum\Support\Random;

/** @internal Synthetic ordinary ADDO subset, without historical/allocation claims. */
final class IcoFaker
{
    public static function build(#[\SensitiveParameter] Random $rng): string
    {
        $body = '';
        for ($position = 0; $position < 7; $position++) {
            $body .= (string) $rng->nextInt(0, 9);
        }

        return $body.IcoChecksum::digit($body);
    }
}
