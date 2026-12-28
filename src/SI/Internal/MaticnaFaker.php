<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SI\Internal;

use Stdnum\Support\Random;

/** @internal Source-qualified entity subset only; unit reference 000, no assignment. */
final class MaticnaFaker
{
    public static function build(#[\SensitiveParameter] Random $rng): string
    {
        do {
            $body = '';
            for ($position = 0; $position < 6; $position++) {
                $body .= (string) $rng->nextInt(0, 9);
            }
            $control = MaticnaChecksum::digit($body);
        } while ($control === null);

        return $body.$control.'000';
    }
}
