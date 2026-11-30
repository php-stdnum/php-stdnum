<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BE\Internal;

use Stdnum\Support\Random;

/** @internal Synthetic local reference, without assignment or nonassignment guarantees. */
final class OgmVcsFaker
{
    public static function build(#[\SensitiveParameter] Random $rng): string
    {
        $body = '';
        for ($position = 0; $position < 10; $position++) {
            $body .= (string) $rng->nextInt(0, 9);
        }

        return $body.OgmVcsCheck::digits($body);
    }
}
