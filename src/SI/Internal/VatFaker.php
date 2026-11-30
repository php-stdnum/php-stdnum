<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SI\Internal;

use Stdnum\Algorithm\Weighted;
use Stdnum\SI\Vat;
use Stdnum\Support\Fake;

/**
 * @internal
 *
 * Bounded VAT formation from BMF's November 2020 construction rules, page 28
 * (docs/reference/si.md#si-vat-provenance). The first digit is nonzero; the seven body digits have weights
 * 8, 7, 6, 5, 4, 3, 2. Remainder 0 has no decimal control; remainder 1 gives zero.
 */
final class VatFaker
{
    private const BODY_WEIGHTS = [8, 7, 6, 5, 4, 3, 2];

    public static function build(?int $seed = null): Vat
    {
        $rng = Fake::rng($seed);
        $prefix = (string) $rng->nextInt(1, 9);
        for ($i = 1; $i < 6; $i++) {
            $prefix .= (string) $rng->nextInt(0, 9);
        }

        // The last body's weight 2 is invertible modulo 11, so its ten
        // possible digits give ten distinct residues. At most one is forbidden:
        // at least nine candidates remain, without retries or seed failures.
        $candidates = [];
        for ($digit = 0; $digit <= 9; $digit++) {
            $body = $prefix.$digit;
            $remainder = Weighted::sum($body, self::BODY_WEIGHTS) % 11;
            if ($remainder !== 0) {
                $candidates[] = $body.($remainder === 1 ? 0 : 11 - $remainder);
            }
        }

        return new Vat($candidates[$rng->nextInt(0, count($candidates) - 1)]);
    }
}
