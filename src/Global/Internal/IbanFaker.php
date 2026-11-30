<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use InvalidArgumentException;
use Stdnum\Algorithm\Iso7064Mod97_10;
use Stdnum\Support\Fake;

/** @internal Local lexical BBAN construction plus the international control only. */
final class IbanFaker
{
    public static function build(#[\SensitiveParameter] string $country, #[\SensitiveParameter] ?int $seed): string
    {
        if ($country !== 'DE' && $country !== 'RO') {
            throw new InvalidArgumentException('IBAN test generation supports only the exact DE and RO country selectors.');
        }
        $random = Fake::rng($seed);
        $bban = '';
        $size = $country === 'DE' ? 18 : 20;
        for ($index = 0; $index < $size; $index++) {
            $alphabet = $country === 'DE' ? '0123456789'
                : ($index < 4 ? 'ABCDEFGHIJKLMNOPQRSTUVWXYZ' : '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ');
            $bban .= $alphabet[$random->nextInt(0, strlen($alphabet) - 1)];
        }

        return $country.Iso7064Mod97_10::checkDigits($bban.$country).$bban;
    }
}
