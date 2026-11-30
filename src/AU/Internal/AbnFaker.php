<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AU\Internal;

use Stdnum\Algorithm\Weighted;
use Stdnum\Support\Fake;

/** @internal The unique-control-pair ABN generation subset (docs/reference/au.md#au-abn-provenance). */
final class AbnFaker
{
    private const BODY_WEIGHTS = [3, 5, 7, 9, 11, 13, 15, 17, 19];

    public static function build(?int $seed = null): string
    {
        $rng = Fake::rng($seed);
        $prefix = '';
        for ($i = 0; $i < 8; $i++) {
            $prefix .= (string) $rng->nextInt(0, 9);
        }

        // A residue 11..88 has exactly one decimal leading pair: 99 - r.
        // Enumerating the final body digit leaves at least eight candidates
        // for every prefix residue, so generation has a fixed work bound.
        $candidates = [];
        for ($digit = 0; $digit <= 9; $digit++) {
            $body = $prefix.$digit;
            $residue = Weighted::sum($body, self::BODY_WEIGHTS) % 89;
            if ($residue >= 11) {
                $candidates[] = (string) (99 - $residue).$body;
            }
        }

        return $candidates[$rng->nextInt(0, count($candidates) - 1)];
    }
}
