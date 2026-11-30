<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CH\Internal;

use Stdnum\Support\Random;

/** @internal Bounded structural specimens in the current nonzero eCH subset. */
final class UidFaker
{
    public static function build(Random $rng): string
    {
        $prefix = (string) $rng->nextInt(1_000_000, 9_999_999);
        $candidates = [];
        for ($last = 0; $last <= 9; $last++) {
            $body = $prefix.$last;
            $check = UidCheckDigit::calculate($body);
            if ($check !== null) {
                $candidates[] = 'CHE'.$body.$check;
            }
        }

        // Weight four is invertible modulo eleven: at most one of the ten
        // eighth digits needs the unusable control ten. Nine or ten remain.
        return $candidates[$rng->nextInt(0, count($candidates) - 1)];
    }
}
