<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NL\Internal;

use Stdnum\Algorithm\Weighted;
use Stdnum\NL\Bsn;
use Stdnum\Support\Fake;

/**
 * @internal
 *
 * RvIG's nine-digit BSN formation: eight body weights 9..2, with final weight
 * -1. The body residue is therefore the control itself; remainder 10 cannot be
 * represented by a decimal digit. Allocation and test reservation are separate
 * from this structural calculation (docs/reference/nl.md#nl-bsn-provenance).
 */
final class BsnFaker
{
    private const BODY_WEIGHTS = [9, 8, 7, 6, 5, 4, 3, 2];

    public static function build(?int $seed = null): Bsn
    {
        $rng = Fake::rng($seed);
        $prefix = str_pad((string) $rng->nextInt(0, 9_999_999), 7, '0', STR_PAD_LEFT);

        // Weight 2 is invertible modulo 11, so these ten last body digits have
        // distinct residues. At most one has residue 10. For the zero prefix,
        // excluding the all-zero result removes one more: at least eight
        // candidates remain, without retries or seed-dependent failures.
        $candidates = [];
        for ($digit = 0; $digit <= 9; $digit++) {
            $body = $prefix.$digit;
            $remainder = Weighted::sum($body, self::BODY_WEIGHTS) % 11;
            if ($remainder < 10 && $body !== '00000000') {
                $candidates[] = $body.$remainder;
            }
        }

        return new Bsn($candidates[$rng->nextInt(0, count($candidates) - 1)]);
    }
}
