<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\DE\Internal;

use Stdnum\Algorithm\Iso7064Mod11_10;
use Stdnum\DE\IdNr;
use Stdnum\Support\Fake;

/** @internal ELSTER §2.2: ordinary double-repeat subset, no allocation promise. */
final class IdNrFaker
{
    public static function build(?int $seed): IdNr
    {
        $rng = Fake::rng($seed);
        $omitted = $rng->nextInt(0, 9);
        $digits = [];
        for ($digit = 0; $digit <= 9; $digit++) {
            if ($digit !== $omitted) {
                $digits[] = $digit;
            }
        }
        $digits[] = $digits[$rng->nextInt(0, 8)];
        // A bounded Fisher-Yates shuffle preserves exactly one double and eight
        // singletons; the permitted triple-repeat variant is never generated.
        for ($i = 9; $i > 0; $i--) {
            $j = $rng->nextInt(0, $i);
            [$digits[$i], $digits[$j]] = [$digits[$j], $digits[$i]];
        }
        if ($digits[0] === 0) {
            // At most two zeroes exist, so a nonzero digit is always present.
            for ($i = 1; $i < 10; $i++) {
                if ($digits[$i] !== 0) {
                    [$digits[0], $digits[$i]] = [$digits[$i], $digits[0]];
                    break;
                }
            }
        }
        $body = implode('', $digits);

        return new IdNr($body.Iso7064Mod11_10::checkDigit($body));
    }
}
