<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO\Internal;

use Stdnum\Algorithm\Weighted;
use Stdnum\RO\Nif;
use Stdnum\Support\Fake;

/** @internal NIF formation supported by the jurisdiction sheet and ANAF D112. */
final class NifFaker
{
    public static function build(?int $seed): Nif
    {
        $rng = Fake::rng($seed);
        $body = '9000';
        for ($i = 0; $i < 8; $i++) {
            $body .= $rng->nextInt(0, 9);
        }
        // The D112 field explicitly names CNP / NIF and includes leading 9.
        // It invokes this equation for the NIF itself; no date is decoded.
        $remainder = Weighted::sum($body, [2, 7, 9, 1, 4, 6, 3, 5, 8, 2, 7, 9]) % 11;

        return new Nif($body.($remainder === 10 ? 1 : $remainder));
    }
}
