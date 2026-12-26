<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Global\InvalidIswcException;

/** @internal ISO 15707:2022 section 4.1; ISWC Agency identity and usage pages. */
final class IswcStructure
{
    /** Called after the original input bound; exact grouping never discards work digits. */
    public static function normalize(#[\SensitiveParameter] string $value): string
    {
        $normalized = trim($value, " \t\n\r\v\f");
        if (str_starts_with($normalized, 'ISWC ')) {
            $normalized = substr($normalized, 5);
        }
        if (str_contains($normalized, '-') || str_contains($normalized, '.')) {
            if (preg_match('/\A[A-Za-z0-9]-(?:[0-9]{3}\.[0-9]{3}\.[0-9]{3}|[0-9]{9})-[0-9]\z/D', $normalized) !== 1) {
                throw InvalidIswcException::invalidFormat($normalized);
            }
            $normalized = strtr($normalized, ['-' => '', '.' => '']);
        } elseif (preg_match('/\A[A-Za-z0-9]+\z/D', $normalized) !== 1
            || preg_match('/\AISWC[A-Za-z0-9][0-9]{10}\z/D', $normalized) === 1) {
            throw InvalidIswcException::invalidFormat($normalized);
        }
        if (strlen($normalized) !== 11) {
            throw InvalidIswcException::invalidLength($normalized);
        }
        if (preg_match('/\A[A-Za-z0-9][0-9]{10}\z/D', $normalized) !== 1) {
            throw InvalidIswcException::invalidFormat($normalized);
        }

        return strtr($normalized, ['t' => 'T']);
    }
}
