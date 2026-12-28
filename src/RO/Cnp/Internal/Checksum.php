<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO\Cnp\Internal;

use Stdnum\Algorithm\Weighted;

/**
 * @internal
 *
 * Romanian CNP checksum algorithm (vimishor/cnp-spec):
 *   weights = 2 7 9 1 4 6 3 5 8 2 7 9
 *   sum = Σ digit[i] * weight[i]    for i = 0..11   (shared {@see Weighted::sum()})
 *   check = sum mod 11
 *   if check == 10 then check = 1
 *
 * The weighted sum is the shared mechanism; the mod-11 reduction and the
 * residue-10 → 1 rule are CNP-specific policy kept here.
 */
final class Checksum
{
    /**
     * @var list<int>
     */
    private const WEIGHTS = [2, 7, 9, 1, 4, 6, 3, 5, 8, 2, 7, 9];

    /**
     * @param string $first12 First 12 digits of a CNP candidate (must be numeric, length 12).
     */
    public static function compute(#[\SensitiveParameter] string $first12): int
    {
        $check = Weighted::sum($first12, self::WEIGHTS) % 11;

        return $check === 10 ? 1 : $check;
    }

    public static function validate(#[\SensitiveParameter] string $cnp13): bool
    {
        if (strlen($cnp13) !== 13) {
            return false;
        }
        $expected = self::compute(substr($cnp13, 0, 12));

        return $expected === (int) $cnp13[12];
    }
}
