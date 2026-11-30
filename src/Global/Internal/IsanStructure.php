<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Global\InvalidIsanException;
use Stdnum\Global\InvalidVisanException;

/** @internal Checked text only; explicit input tolerances in global.isan, global.visan. */
final class IsanStructure
{
    /** Called after the original byte bound; never drops significant zeroes or controls. */
    public static function normalize(#[\SensitiveParameter] string $value, #[\SensitiveParameter] bool $version = false): string
    {
        $exception = $version ? InvalidVisanException::class : InvalidIsanException::class;
        $normalized = strtoupper(trim($value, " \t\n\r\v\f"));
        if (str_starts_with($normalized, 'ISAN ')) {
            $normalized = substr($normalized, 5);
        }
        if (str_contains($normalized, '-') || str_contains($normalized, ' ')) {
            $tail = $version ? '(?:[ -][0-9A-F]{4}){2}[ -][0-9A-Z]' : '';
            if (preg_match('/\A[0-9A-F]{4}(?:[ -][0-9A-F]{4}){3}[ -][0-9A-Z]'.$tail.'\z/D', $normalized) !== 1) {
                throw $exception::invalidFormat($normalized);
            }
            $normalized = str_replace(['-', ' '], '', $normalized);
        } elseif (preg_match('/\A[0-9A-Z]+\z/D', $normalized) !== 1) {
            throw $exception::invalidFormat($normalized);
        }
        if (strlen($normalized) !== ($version ? 26 : 17)) {
            throw $exception::invalidLength($normalized);
        }
        $pattern = $version ? '/\A[0-9A-F]{16}[0-9A-Z][0-9A-F]{8}[0-9A-Z]\z/D' : '/\A[0-9A-F]{16}[0-9A-Z]\z/D';
        if (preg_match($pattern, $normalized) !== 1) {
            throw $exception::invalidFormat($normalized);
        }

        return $normalized;
    }
}
