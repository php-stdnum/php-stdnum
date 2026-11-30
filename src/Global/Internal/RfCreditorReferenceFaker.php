<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Algorithm\Iso7064Mod97_10;
use Stdnum\Support\Random;

/** @internal Synthetic reference text and canonical control; no assignment guarantee. */
final class RfCreditorReferenceFaker
{
    private const string ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

    public static function build(#[\SensitiveParameter] Random $rng): string
    {
        $length = $rng->nextInt(1, 21);
        $reference = '';
        for ($position = 0; $position < $length; $position++) {
            $reference .= self::ALPHABET[$rng->nextInt(0, 61)];
        }

        return 'RF'.Iso7064Mod97_10::checkDigits($reference.'RF').$reference;
    }
}
