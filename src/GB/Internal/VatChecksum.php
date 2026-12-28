<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\GB\Internal;

use Stdnum\Algorithm\Weighted;

/** @internal BMF November 2020, GB VAT table, printed pages 8–9. */
final class VatChecksum
{
    private const array WEIGHTS = [8, 7, 6, 5, 4, 3, 2];

    /** The caller supplies exactly nine ASCII digits, independently of a suffix. */
    public static function isValid(#[\SensitiveParameter] string $core): bool
    {
        $total = Weighted::sum($core, self::WEIGHTS) + 10 * (int) $core[7] + (int) $core[8];

        return $total % 97 === 0 || ($total + 55) % 97 === 0;
    }

    /** Least nonnegative MOD97 control, for exactly seven ASCII body digits. */
    public static function calculate(#[\SensitiveParameter] string $body): string
    {
        return sprintf('%02d', (97 - Weighted::sum($body, self::WEIGHTS) % 97) % 97);
    }
}
