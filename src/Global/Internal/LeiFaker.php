<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Algorithm\Iso7064Mod97_10;
use Stdnum\Support\Fake;

/** @internal Bounded local structural subset, never LOU issuance or a reserved test identity. */
final class LeiFaker
{
    public static function build(#[\SensitiveParameter] ?int $seed): string
    {
        $random = Fake::rng($seed);
        $alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        // GLEIF's published LEI supplies the prefix's identity, not an allocation
        // range or a claim that arbitrary bodies were assigned by that issuer.
        $body = '506700';
        for ($index = 0; $index < 12; $index++) {
            $body .= $alphabet[$random->nextInt(0, 35)];
        }

        return $body.Iso7064Mod97_10::checkDigits($body);
    }
}
