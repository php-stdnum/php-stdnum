<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\GB\Internal;

use Stdnum\Algorithm\Weighted;

/** @internal HMRC's UTR leading-control equation, independently expressed. */
final class UtrChecksum
{
    private const array WEIGHTS = [6, 7, 8, 9, 10, 5, 4, 3, 2];

    /** Indexed by weighted body sum modulo eleven, including its exceptional residues. */
    private const array CONTROL = [2, 1, 9, 8, 7, 6, 5, 4, 3, 2, 1];

    /** The caller supplies exactly ten ASCII digits with the control FIRST. */
    public static function isValid(#[\SensitiveParameter] string $core): bool
    {
        return $core[0] === self::calculate(substr($core, 1));
    }

    /** The caller supplies exactly nine ASCII body digits, preserving zeros. */
    public static function calculate(#[\SensitiveParameter] string $body): string
    {
        return (string) self::CONTROL[Weighted::sum($body, self::WEIGHTS) % 11];
    }
}
