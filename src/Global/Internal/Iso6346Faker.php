<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Support\Random;

/** @internal Local formation and control only; no licensed prefix or container assignment. */
final class Iso6346Faker
{
    public static function build(#[\SensitiveParameter] Random $rng): string
    {
        $body = '';
        for ($position = 0; $position < 3; $position++) {
            $body .= 'ABCDEFGHIJKLMNOPQRSTUVWXYZ'[$rng->nextInt(0, 25)];
        }
        $body .= 'UJZ'[$rng->nextInt(0, 2)];
        for ($position = 0; $position < 6; $position++) {
            $body .= (string) $rng->nextInt(0, 9);
        }

        return $body.Iso6346Checksum::checkDigit($body);
    }
}
