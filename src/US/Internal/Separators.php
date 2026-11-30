<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\US\Internal;

/**
 * Presentation tolerance shared by the four US tax-identifier types.
 *
 * Only ASCII whitespace and the conventional hyphen are removed. Punctuation,
 * country prefixes and non-ASCII digits remain for the type to reject.
 *
 * @internal
 */
final class Separators
{
    public static function strip(#[\SensitiveParameter] string $value): string
    {
        return preg_replace('/[\x09-\x0D \-]+/', '', $value) ?? $value;
    }
}
