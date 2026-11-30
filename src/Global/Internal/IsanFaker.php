<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Support\Random;

/** @internal Sixteen finite local hex draws; never assignment or reserved test data. */
final class IsanFaker
{
    public static function build(#[\SensitiveParameter] Random $random): string
    {
        $body = '';
        for ($position = 0; $position < 16; $position++) {
            $body .= '0123456789ABCDEF'[$random->nextInt(0, 15)];
        }

        return $body.IsanChecksum::checkDigit($body);
    }
}
