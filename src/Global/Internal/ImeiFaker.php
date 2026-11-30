<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Algorithm\Luhn;
use Stdnum\Support\Random;

/** @internal Local checked-display construction, never TAC authorization or device assignment. */
final class ImeiFaker
{
    public static function build(#[\SensitiveParameter] Random $rng): string
    {
        $body = '';
        for ($position = 0; $position < 14; $position++) {
            $body .= (string) $rng->nextInt(0, 9);
        }

        return $body.Luhn::checkDigit($body);
    }
}
