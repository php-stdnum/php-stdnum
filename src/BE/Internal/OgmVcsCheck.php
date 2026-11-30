<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BE\Internal;

use function Stdnum\Support\modDecimalString;

/** @internal Febelfin OGM/VCS controls; input is a ten-digit ASCII decimal body. */
final class OgmVcsCheck
{
    public static function digits(#[\SensitiveParameter] string $body): string
    {
        $remainder = modDecimalString($body, 97);

        return sprintf('%02d', $remainder === 0 ? 97 : $remainder);
    }
}
