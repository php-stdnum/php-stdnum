<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Support;

/**
 * The digit fold behind {@see modDecimalString()}, which delegates here; that
 * function's documentation gives the reason for the fold and its precondition.
 *
 * It is a class because Composer declares the function from `src/Support/functions.php`
 * before Pest's mutation stream wrapper starts, so a mutant of a body written there
 * would never run; a class is autoloaded when first used, after the wrapper serves the
 * mutated source.
 *
 * @internal
 */
final class DecimalString
{
    /**
     * `$digits` modulo `$mod`, folded in digit by digit (`r = (r·10 + dᵢ) mod n`).
     */
    public static function mod(#[\SensitiveParameter] string $digits, int $mod): int
    {
        $remainder = 0;
        // With a remainder below mod, the next digit step is at most 10 * mod - 1.
        $safeModulus = intdiv(PHP_INT_MAX, 10);
        $length = strlen($digits);
        for ($i = 0; $i < $length; $i++) {
            $digit = ord($digits[$i]) - 48;
            if ($mod <= $safeModulus) {
                $remainder = ($remainder * 10 + $digit) % $mod;
            } else {
                // For m = 10t + u and r = qt + s, 10r + d ≡ 10s + d − qu (mod m).
                // Here t is positive, 10s + d < m, and 0 ≤ qu ≤ 90.
                $tens = intdiv($mod, 10);
                $groups = intdiv($remainder, $tens);
                $remainder = ($remainder % $tens) * 10 + $digit - $groups * ($mod % 10);
                if ($remainder < 0) {
                    $remainder += $mod;
                }
            }
        }

        return $remainder;
    }
}
