<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NO\Internal;

use Stdnum\Support\Random;

/** @internal Finite construction using Brreg's sourced control formula. */
final class OrganisationFaker
{
    public static function build(Random $rng): string
    {
        $prefix = sprintf('%07d', $rng->nextInt(0, 9_999_999));
        $candidates = [];
        for ($last = 0; $last <= 9; $last++) {
            $body = $prefix.$last;
            $check = OrganisationCheckDigit::calculate($body);
            if ($check !== null) {
                $candidates[] = $body.$check;
            }
        }

        // Weight 2 is invertible modulo 11. At most one of these ten bodies has
        // unusable residue 1, so the list always contains nine or ten candidates.
        return $candidates[$rng->nextInt(0, count($candidates) - 1)];
    }
}
