<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Global\InvalidDoiException;

/** @internal DOI Handbook September 2025, body 4.3 and 4.7; global.doi. */
final class DoiStructure
{
    /** Original input has already passed the shared byte bound. */
    public static function normalize(#[\SensitiveParameter] string $value): string
    {
        if (str_starts_with($value, 'https://doi.org/')) {
            $path = substr($value, 16);
            // Exactly the documented envelope and encoded component alphabet.
            // The first slash is structural; suffix slashes must be escaped.
            if (preg_match("#\A[0-9]+(?:\.[0-9]+)*/(?:[A-Za-z0-9._!$&'()*+;=:@~-]|%[0-9A-Fa-f]{2})+\z#D", $path) !== 1) {
                throw InvalidDoiException::invalidFormat($value);
            }
            $value = rawurldecode($path);
        }

        $separator = strpos($value, '/');
        if ($separator === false) {
            throw InvalidDoiException::invalidFormat($value);
        }
        $prefix = substr($value, 0, $separator);
        $suffix = substr($value, $separator + 1);
        if (preg_match('/\A[0-9]+(?:\.[0-9]+)*\z/D', $prefix) !== 1 || $prefix === '10' || ! DoiGraphic::accepts($suffix)) {
            throw InvalidDoiException::invalidFormat($value);
        }

        // Byte translation affects Basic Latin only. No Unicode folding,
        // normalization, trimming or interpretation of literal percent text.
        return strtr($value, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz');
    }

    /** Encode components once, retaining the Handbook's exact safe alphabet. */
    public static function uri(#[\SensitiveParameter] string $value): string
    {
        $separator = strpos($value, '/');
        if ($separator === false) {
            throw InvalidDoiException::invalidFormat($value);
        }

        return 'https://doi.org/'.self::encode(substr($value, 0, $separator)).'/'.self::encode(substr($value, $separator + 1));
    }

    private static function encode(#[\SensitiveParameter] string $component): string
    {
        return strtr(rawurlencode($component), [
            '%21' => '!', '%24' => '$', '%26' => '&', '%27' => "'", '%28' => '(', '%29' => ')',
            '%2A' => '*', '%2B' => '+', '%3B' => ';', '%3D' => '=', '%3A' => ':', '%40' => '@',
        ]);
    }
}
