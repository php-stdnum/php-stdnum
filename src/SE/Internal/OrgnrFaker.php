<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SE\Internal;

use Stdnum\Algorithm\Luhn;
use Stdnum\Support\Random;

/** @internal Issuer-qualified width, third digit and control; no allocation claim. */
final class OrgnrFaker
{
    public static function build(#[\SensitiveParameter] Random $rng): string
    {
        $body = '';
        for ($position = 0; $position < 9; $position++) {
            $body .= (string) $rng->nextInt($position === 2 ? 2 : 0, 9);
        }

        return $body.Luhn::checkDigit($body);
    }
}
