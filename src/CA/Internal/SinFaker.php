<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CA\Internal;

use Stdnum\Algorithm\Luhn;
use Stdnum\Support\Random;

/** @internal Bounded structural specimens, without issuance or holder claims. */
final class SinFaker
{
    /** Initial 1–7, seven further body digits, then the forward Luhn control. */
    public static function build(#[\SensitiveParameter] Random $rng): string
    {
        $body = (string) $rng->nextInt(1, 7).sprintf('%07d', $rng->nextInt(0, 9_999_999));

        return $body.Luhn::checkDigit($body);
    }
}
