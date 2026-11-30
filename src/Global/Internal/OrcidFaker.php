<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Support\Random;

/** @internal Finite local test construction; no assignment or reserved domain. */
final class OrcidFaker
{
    public static function build(#[\SensitiveParameter] Random $random): string
    {
        $body = '00000002';
        for ($position = 0; $position < 7; $position++) {
            $body .= (string) $random->nextInt(0, 9);
        }

        return $body.IsniChecksum::checkDigit($body);
    }
}
