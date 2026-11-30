<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\PL\Internal;

use Stdnum\Support\Random;

/** @internal Synthetic structural construction; no allocation or existence claim. */
final class RegonFaker
{
    public static function build(#[\SensitiveParameter] Random $rng, #[\SensitiveParameter] bool $localUnit = false): string
    {
        $body = '';
        for ($i = 0; $i < 8; $i++) {
            $body .= (string) $rng->nextInt(0, 9);
        }
        $parent = $body.RegonChecksum::digit($body);
        if (! $localUnit) {
            return $parent;
        }

        $body = $parent;
        for ($i = 0; $i < 4; $i++) {
            $body .= (string) $rng->nextInt(0, 9);
        }

        return $body.RegonChecksum::digit($body);
    }
}
