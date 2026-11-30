<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NZ\Internal;

use Stdnum\Algorithm\Weighted;

/** @internal IRD's current bank-level selectors and additional 2016 bank/branch selectors (docs/reference/nz.md#nz-bank-account-provenance). */
final class BankAccountChecksum
{
    /** Null means the padded 2/4/8/4 account has no qualified control. */
    public static function verify(#[\SensitiveParameter] string $canonical): ?bool
    {
        $bank = (int) substr($canonical, 0, 2);
        $branch = substr($canonical, 2, 4);
        $base = substr($canonical, 6, 8);
        $suffix = substr($canonical, 14, 4);

        // Historic ranges identify the applicable algorithm. An unlisted branch remains admissible.
        return match (true) {
            $bank === 8 => Weighted::sum(substr($base, 1), [7, 6, 5, 4, 3, 2, 1]) % 11 === 0,
            $bank === 9 && $branch === '0000' => self::foldedSum(substr($base, -4).substr($suffix, -1), [5, 4, 3, 2, 1]) % 11 === 0,
            $bank === 25, $bank === 33 && $branch >= '6700' && $branch <= '6799' => Weighted::sum(substr($base, 1), [1, 7, 3, 1, 7, 3, 1]) % 10 === 0,
            $bank === 26 && $branch >= '2600' && $branch <= '2699',
            $bank === 28 && $branch >= '2100' && $branch <= '2149',
            $bank === 29 && $branch >= '2150' && $branch <= '2299' => self::foldedSum(substr($base, 1).substr($suffix, 1), [1, 3, 7, 1, 3, 7, 1, 3, 7, 1]) % 10 === 0,
            ($bank >= 1 && $bank <= 6), ($bank >= 10 && $bank <= 24), in_array($bank, [27, 30, 38, 88], true),
            $bank === 35 && $branch >= '2400' && $branch <= '2499' => self::acceptsAorB($branch, $base),
            default => null,
        };
    }

    private static function acceptsAorB(#[\SensitiveParameter] string $branch, #[\SensitiveParameter] string $base): bool
    {
        $sum = Weighted::sum(substr($base, 2), [10, 5, 8, 4, 2, 1]);
        if ($base < '00990000') {
            $sum += Weighted::sum($branch, [6, 3, 7, 9]);
        }

        return $sum % 11 === 0;
    }

    /** @param list<int> $weights */
    private static function foldedSum(#[\SensitiveParameter] string $digits, #[\SensitiveParameter] array $weights): int
    {
        $sum = 0;
        foreach ($weights as $i => $weight) {
            $product = (int) $digits[$i] * $weight;
            $sum += $product === 0 ? 0 : 1 + ($product - 1) % 9;
        }

        return $sum;
    }
}
