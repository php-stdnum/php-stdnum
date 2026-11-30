<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Support\Random;

/** @internal Nonzero-leading local synthetic subset; never issuer allocation. */
final class ImoFaker
{
    public static function build(#[\SensitiveParameter] Random $rng): string
    {
        $body = (string) $rng->nextInt(1, 9);
        for ($position = 0; $position < 5; $position++) {
            $body .= (string) $rng->nextInt(0, 9);
        }

        return $body.ImoChecksum::checkDigit($body);
    }
}
