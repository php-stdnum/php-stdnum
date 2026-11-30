<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Support\Random;

/** @internal Local structural construction, never an ISWC allocation operation. */
final class IswcFaker
{
    public static function build(#[\SensitiveParameter] Random $random): string
    {
        $body = str_pad((string) $random->nextInt(1, 999999999), 9, '0', STR_PAD_LEFT);

        return 'T'.$body.IswcChecksum::checkDigit($body);
    }
}
