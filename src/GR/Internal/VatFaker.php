<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\GR\Internal;

use Stdnum\Support\Random;

/** @internal Bounded current entity-shaped AFM construction; see gr.vat. */
final class VatFaker
{
    /** Two draws; the doubling polynomial equals weights 256,128,...,2. */
    public static function build(#[\SensitiveParameter] Random $rng): string
    {
        $body = (string) $rng->nextInt(7, 9).sprintf('%07d', $rng->nextInt(0, 9_999_999));
        $sum = 0;
        for ($index = 0; $index < 8; $index++) {
            $sum = 2 * ($sum + (int) $body[$index]);
        }

        return $body.($sum % 11 % 10);
    }
}
