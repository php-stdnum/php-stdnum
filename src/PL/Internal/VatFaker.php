<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\PL\Internal;

use Stdnum\Algorithm\Weighted;
use Stdnum\PL\Vat;
use Stdnum\Support\Fake;

/**
 * @internal
 *
 * NIP formation, Poland's jurisdiction-supplied TIN specification section 2.2
 * (docs/reference/pl.md#pl-nip-vat-provenance). The weighted remainder modulo 11 is the control; remainder 10
 * cannot be represented by one digit.
 */
final class VatFaker
{
    private const BODY_WEIGHTS = [6, 5, 7, 2, 3, 4, 5, 6, 7];

    public static function build(?int $seed = null): Vat
    {
        $rng = Fake::rng($seed);
        $prefix = '';
        for ($i = 0; $i < 8; $i++) {
            $prefix .= (string) $rng->nextInt(0, 9);
        }

        // Multiplication by the final weight 7 is invertible modulo 11.
        // Ten final digits therefore have distinct residues, leaving at least
        // nine with a decimal control. Enumerating them bounds the work.
        $candidates = [];
        for ($digit = 0; $digit <= 9; $digit++) {
            $body = $prefix.$digit;
            $control = Weighted::sum($body, self::BODY_WEIGHTS) % 11;
            if ($control !== 10) {
                $candidates[] = $body.$control;
            }
        }

        return new Vat($candidates[$rng->nextInt(0, count($candidates) - 1)]);
    }
}
