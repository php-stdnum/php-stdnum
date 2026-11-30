<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BR\Internal;

use Stdnum\Algorithm\Weighted;

/** @internal RFB CPF: nine decimal body positions, then two successive controls. */
final class CpfChecksum
{
    public static function digits(#[\SensitiveParameter] string $body): string
    {
        $first = self::digit($body, [10, 9, 8, 7, 6, 5, 4, 3, 2]);

        return $first.self::digit($body.$first, [11, 10, 9, 8, 7, 6, 5, 4, 3, 2]);
    }

    /** @param list<int> $weights */
    private static function digit(#[\SensitiveParameter] string $body, #[\SensitiveParameter] array $weights): string
    {
        $remainder = Weighted::sum($body, $weights) % 11;

        return $remainder < 2 ? '0' : (string) (11 - $remainder);
    }
}
