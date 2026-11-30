<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\FR\Internal;

use Stdnum\Algorithm\Luhn;
use Stdnum\Support\Random;

/** @internal Ordinary structural construction, using one coherent local stream. */
final class SiretFaker
{
    public static function build(#[\SensitiveParameter] Random $rng): string
    {
        $siren = SirenFaker::build($rng);
        if ($siren === '356000000') {
            // One finite remapping excludes the special issuer without another
            // draw. This distribution is a library policy, not an allocation rule.
            $body = '35600001';
            $siren = $body.Luhn::checkDigit($body);
        }
        $body = $siren.sprintf('%04d', $rng->nextInt(0, 9999));

        return $body.Luhn::checkDigit($body);
    }
}
