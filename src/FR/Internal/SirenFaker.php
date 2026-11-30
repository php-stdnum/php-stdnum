<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\FR\Internal;

use Stdnum\Algorithm\Luhn;
use Stdnum\Support\Random;

/** @internal Bounded structural construction, not issuer allocation. */
final class SirenFaker
{
    public static function build(#[\SensitiveParameter] Random $rng): string
    {
        // Nonzero-leading is a local sampling choice; one draw, no retry.
        $body = (string) $rng->nextInt(10_000_000, 99_999_999);

        return $body.Luhn::checkDigit($body);
    }
}
