<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Global\InvalidIsrcException;

/** @internal IFPI Handbook 2021 sections 3.3/5 and Bulletin 2015/01 revision 3. */
final class IsrcStructure
{
    /** Called after the original input bound; never pads, truncates or infers a date. */
    public static function normalize(#[\SensitiveParameter] string $value): string
    {
        $normalized = trim($value, " \t\n\r\v\f");
        if (str_starts_with($normalized, 'ISRC ')) {
            $normalized = substr($normalized, 5);
        }
        if (str_contains($normalized, '-')) {
            if (preg_match('/\A[A-Za-z]{2}-[A-Za-z0-9]{3}-[0-9]{2}-[0-9]{5}\z/D', $normalized) !== 1) {
                throw InvalidIsrcException::invalidFormat($normalized);
            }
            $normalized = str_replace('-', '', $normalized);
        } elseif (preg_match('/\A[A-Za-z0-9]+\z/D', $normalized) !== 1
            || preg_match('/\AISRC[A-Za-z]{2}[A-Za-z0-9]{3}[0-9]{7}\z/D', $normalized) === 1) {
            throw InvalidIsrcException::invalidFormat($normalized);
        }
        if (strlen($normalized) !== 12) {
            throw InvalidIsrcException::invalidLength($normalized);
        }
        if (preg_match('/\A[A-Za-z]{2}[A-Za-z0-9]{3}[0-9]{7}\z/D', $normalized) !== 1) {
            throw InvalidIsrcException::invalidFormat($normalized);
        }

        return strtr($normalized, 'abcdefghijklmnopqrstuvwxyz', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ');
    }
}
