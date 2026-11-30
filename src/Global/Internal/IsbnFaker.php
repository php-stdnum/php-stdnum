<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Support\Random;

/** @internal Group-0-shaped structural sampling, without publisher allocation. */
final class IsbnFaker
{
    public static function build10(#[\SensitiveParameter] Random $rng): string
    {
        $body = self::body($rng);

        return $body.Isbn10Checksum::checkDigit($body);
    }

    public static function build13(#[\SensitiveParameter] Random $rng): string
    {
        $body = '978'.self::body($rng);

        return $body.GtinChecksum::checkDigit($body);
    }

    private static function body(#[\SensitiveParameter] Random $rng): string
    {
        $body = '0';
        for ($position = 0; $position < 8; $position++) {
            $body .= (string) $rng->nextInt(0, 9);
        }

        return $body;
    }
}
