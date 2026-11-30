<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AU\Internal;

/** @internal Whitespace tolerance for the Australian numeric identifiers. */
final class NumberInput
{
    public static function compact(#[\SensitiveParameter] string $value): string
    {
        return preg_replace('/\s+/', '', $value) ?? '';
    }
}
