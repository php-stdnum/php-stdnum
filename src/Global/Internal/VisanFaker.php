<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Support\Random;

/** @internal Twenty-four finite local hex draws; version fields confer no registration. */
final class VisanFaker
{
    public static function build(#[\SensitiveParameter] Random $random): string
    {
        $isan = IsanFaker::build($random);
        $version = '';
        for ($position = 0; $position < 8; $position++) {
            $version .= '0123456789ABCDEF'[$random->nextInt(0, 15)];
        }

        return $isan.$version.IsanChecksum::checkDigit(substr($isan, 0, 16).$version);
    }
}
