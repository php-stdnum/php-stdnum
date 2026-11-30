<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use InvalidArgumentException;
use Stdnum\Support\Fake;

/** @internal LEXICAL_ONLY: no directory allocation, checksum or network profile. */
final class BicFaker
{
    public static function build(#[\SensitiveParameter] string $country, #[\SensitiveParameter] ?int $seed): string
    {
        if ($country !== 'DE' && $country !== 'RO') {
            throw new InvalidArgumentException('BIC test generation supports only the exact DE and RO country selectors.');
        }
        $random = Fake::rng($seed);
        $letters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $alphanumeric = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $prefix = '';
        for ($index = 0; $index < 4; $index++) {
            $prefix .= $letters[$random->nextInt(0, 25)];
        }
        $suffix = '';
        for ($index = 0; $index < 2; $index++) {
            $suffix .= $alphanumeric[$random->nextInt(0, 35)];
        }

        return $prefix.$country.$suffix;
    }
}
