<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BR\Internal;

/** @internal RFB/SERPRO ASCII-48 applies equally to legacy digits and A-Z. */
final class CnpjChecksum
{
    public static function digits(#[\SensitiveParameter] string $body): string
    {
        $first = self::digit($body, [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);

        return $first.self::digit($body.$first, [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
    }

    /** @param list<int> $weights */
    private static function digit(#[\SensitiveParameter] string $body, #[\SensitiveParameter] array $weights): string
    {
        $sum = 0;
        foreach ($weights as $position => $weight) {
            $sum += (ord($body[$position]) - 48) * $weight;
        }
        $remainder = $sum % 11;

        return $remainder < 2 ? '0' : (string) (11 - $remainder);
    }
}
