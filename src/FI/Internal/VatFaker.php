<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\FI\Internal;

use Stdnum\Algorithm\Weighted;
use Stdnum\FI\Vat;
use Stdnum\Support\Fake;

/**
 * @internal
 *
 * Finnish Business ID formation, Verohallinto VH/6207/00.01.00/2022 section
 * 1.1 (docs/reference/fi.md#fi-vat-provenance). Seven body digits have weights 7,9,10,5,8,4,2. Remainder
 * zero gives control zero, remainder one has no control, otherwise 11 minus
 * the remainder is the control.
 */
final class VatFaker
{
    private const BODY_WEIGHTS = [7, 9, 10, 5, 8, 4, 2];

    public static function build(?int $seed = null): Vat
    {
        $rng = Fake::rng($seed);
        $prefix = '';
        for ($i = 0; $i < 6; $i++) {
            $prefix .= (string) $rng->nextInt(0, 9);
        }

        // The ten last digits yield ten distinct residues modulo 11 because
        // their weight 2 is invertible. At most one has remainder 1, so at
        // least nine candidates remain. There are no retries or seed failures.
        $candidates = [];
        for ($digit = 0; $digit <= 9; $digit++) {
            $body = $prefix.$digit;
            $remainder = Weighted::sum($body, self::BODY_WEIGHTS) % 11;
            if ($remainder !== 1) {
                $candidates[] = $body.($remainder === 0 ? 0 : 11 - $remainder);
            }
        }

        return new Vat($candidates[$rng->nextInt(0, count($candidates) - 1)]);
    }
}
