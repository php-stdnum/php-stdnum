<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BR\Internal;

use Stdnum\Support\Random;

/** @internal Bounded synthetic CPF construction; no holder or allocation claims. */
final class CpfFaker
{
    public static function build(#[\SensitiveParameter] Random $rng): string
    {
        $prefix = sprintf('%08d', $rng->nextInt(0, 99_999_999));
        $candidates = '0123456789';
        if ($prefix === str_repeat($prefix[0], 8)) {
            $candidates = str_replace($prefix[0], '', $candidates);
        }
        $body = $prefix.$candidates[$rng->nextInt(0, strlen($candidates) - 1)];

        return $body.CpfChecksum::digits($body);
    }
}
