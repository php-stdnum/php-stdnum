<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\FI\Internal;

use Stdnum\Support\Random;

/** @internal Bounded synthetic Business ID construction, without allocation claims. */
final class YtunnusFaker
{
    public static function build(#[\SensitiveParameter] Random $rng): string
    {
        $prefix = sprintf('%06d', $rng->nextInt(0, 999999));
        $candidates = [];
        for ($last = 0; $last < 10; $last++) {
            $body = $prefix.$last;
            $control = YtunnusChecksum::digit($body);
            if ($control !== null) {
                $candidates[] = $body.$control;
            }
        }

        return $candidates[$rng->nextInt(0, count($candidates) - 1)];
    }
}
