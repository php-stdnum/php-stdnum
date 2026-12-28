<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Support\Random;

/** @internal Local TAC/SNR sampling and ordinary SVN 00..98; no assignment or checksum. */
final class ImeisvFaker
{
    public static function build(#[\SensitiveParameter] Random $rng): string
    {
        $body = '';
        for ($position = 0; $position < 14; $position++) {
            $body .= (string) $rng->nextInt(0, 9);
        }

        return $body.str_pad((string) $rng->nextInt(0, 98), 2, '0', STR_PAD_LEFT);
    }
}
