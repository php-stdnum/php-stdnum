<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NO\Internal;

use LogicException;
use Stdnum\NO\PersonalChecksumPolicy;
use Stdnum\Support\Random;

/** @internal Bounded structural specimens; no assignment, reservation or holder. */
final class PersonalNumberFaker
{
    /** Four PRNG draws followed by a finite cyclic search over individual digits. */
    public static function build(#[\SensitiveParameter] Random $rng, #[\SensitiveParameter] bool $dNumber): string
    {
        $year = $rng->nextInt(0, 99);
        $month = $rng->nextInt(1, 12);
        $lastDay = match ($month) {
            2 => $year % 4 === 0 ? 29 : 28,
            4, 6, 9, 11 => 30,
            default => 31,
        };
        $day = $rng->nextInt(1, $lastDay);
        $start = $rng->nextInt(0, 999);
        $prefix = sprintf('%02d%02d%02d', $day + ($dNumber ? 40 : 0), $month, $year);

        for ($offset = 0; $offset < 1000; $offset++) {
            $body = $prefix.sprintf('%03d', ($start + $offset) % 1000);
            $first = PersonalNumberChecksum::firstControls($body, PersonalChecksumPolicy::Legacy);
            if ($first === []) {
                continue;
            }
            $second = PersonalNumberChecksum::secondControl($body.$first[0]);
            if ($second !== null) {
                return $body.$first[0].$second;
            }
        }

        // For a fixed first eight digits, the ten possible ninth digits exclude
        // at most one unusable k1 and one unusable k2: their respective slopes
        // modulo 11 are 2 and (3-2*2)=-1. At least eight candidates remain in that
        // block alone; the complete 000..999 domain therefore cannot be empty.
        throw new LogicException('Norwegian structural control candidate domain is unexpectedly empty.');
    }
}
