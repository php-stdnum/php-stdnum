<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Global\InvalidIsniException;

/** @internal ISO 27729:2024 section 4; explicit library input tolerances in global.isni. */
final class IsniStructure
{
    /** Called after the original byte bound; every significant digit is retained. */
    public static function normalize(#[\SensitiveParameter] string $value): string
    {
        $normalized = trim($value, " \t\n\r\v\f");
        if (str_starts_with($normalized, 'ISNI ')) {
            $normalized = substr($normalized, 5);
        }
        if (str_contains($normalized, ' ')) {
            if (preg_match('/\A[0-9]{4} [0-9]{4} [0-9]{4} [0-9]{3}[0-9Xx]\z/D', $normalized) !== 1) {
                throw InvalidIsniException::invalidFormat($normalized);
            }
            $normalized = str_replace(' ', '', $normalized);
        } elseif (preg_match('/\A[0-9]+[Xx]?\z/D', $normalized) !== 1) {
            throw InvalidIsniException::invalidFormat($normalized);
        }
        if (strlen($normalized) !== 16) {
            throw InvalidIsniException::invalidLength($normalized);
        }

        return strtr($normalized, ['x' => 'X']);
    }
}
