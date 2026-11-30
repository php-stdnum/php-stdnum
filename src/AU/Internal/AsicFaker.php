<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AU\Internal;

use Stdnum\Support\Fake;

/** @internal ASIC's constructive eight-digit body and control (au.acn, au.arbn). */
final class AsicFaker
{
    public static function build(?int $seed = null): string
    {
        $rng = Fake::rng($seed);
        $body = '';
        for ($i = 0; $i < 8; $i++) {
            $body .= (string) $rng->nextInt(0, 9);
        }

        return $body.AsicChecksum::digit($body);
    }
}
