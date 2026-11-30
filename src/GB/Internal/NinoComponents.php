<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\GB\Internal;

/** @internal HMRC NIM39110 permanent-NINO component restrictions. */
final class NinoComponents
{
    private const string UNUSED_LETTERS = 'DFIQUV';

    private const array UNUSED_PREFIXES = ['BG', 'GB', 'KN', 'NK', 'NT', 'TN', 'ZZ'];

    /** The caller has established the two-letter/six-digit/one-letter shape. */
    public static function areValid(#[\SensitiveParameter] string $number): bool
    {
        return ! str_contains(self::UNUSED_LETTERS, $number[0])
            && ! str_contains(self::UNUSED_LETTERS, $number[1])
            && $number[1] !== 'O'
            && ! in_array(substr($number, 0, 2), self::UNUSED_PREFIXES, true)
            && str_contains('ABCD', $number[8]);
    }
}
