<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SK\Internal;

use Stdnum\SK\Vat;
use Stdnum\Support\Fake;

/** @internal Issuer-approved 2020 subset; not a current rejecting validator rule. */
final class VatFaker
{
    public static function build(?int $seed): Vat
    {
        $rng = Fake::rng($seed);
        $thirds = [2, 3, 4, 7, 8, 9];
        $prefix = $rng->nextInt(1, 9).$rng->nextInt(0, 9).$thirds[$rng->nextInt(0, 5)]
            .sprintf('%05d', $rng->nextInt(0, 99_999));
        $candidates = [];
        for ($digit = 0; $digit <= 9; $digit++) {
            $body = $prefix.$digit;
            $check = (11 - ((int) ($body.'0') % 11)) % 11;
            if ($check !== 10) {
                $candidates[] = $body.$check;
            }
        }

        // Varying one penultimate digit covers ten different residues; at most
        // one has no decimal control, so a candidate always exists.
        return new Vat($candidates[$rng->nextInt(0, count($candidates) - 1)]);
    }
}
