<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Global\InvalidIsmnException;

/** @internal ISMN Users' Manual 2016, sections 2.1/2.2; grouping never proves allocation. */
final class IsmnStructure
{
    /** Called only after the original input bound; preserves every significant zero. */
    public static function normalize(#[\SensitiveParameter] string $value): string
    {
        $normalized = trim($value, " \t\n\r\v\f");
        if (str_starts_with($normalized, 'ISMN ')) {
            $normalized = substr($normalized, 5);
        }
        if (preg_match('/\A(?:M[0-9]*|[0-9]+)\z/D', $normalized) === 1) {
            $legacy = str_starts_with($normalized, 'M');
            if (strlen($normalized) !== ($legacy ? 10 : 13)) {
                throw InvalidIsmnException::invalidLength($normalized);
            }

            return $legacy ? '9790'.substr($normalized, 1) : $normalized;
        }

        if (preg_match('/\A(?:979-0|9790)([- ])([0-9]{3,7})\1([0-9]{1,5})\1([0-9])\z/D', $normalized, $parts) === 1
            || preg_match('/\AM([- ])([0-9]{3,7})\1([0-9]{1,5})\1([0-9])\z/D', $normalized, $parts) === 1) {
            [, , $registrant, $item, $control] = $parts;
        } elseif (preg_match('/\A979 0 ([0-9]{3,7}) ([0-9]{1,5}) ([0-9])\z/D', $normalized, $parts) === 1) {
            [, $registrant, $item, $control] = $parts;
        } elseif (preg_match('/\AM([0-9]{3,7})([- ])([0-9]{1,5})\2([0-9])\z/D', $normalized, $parts) === 1) {
            [, $registrant, , $item, $control] = $parts;
        } else {
            throw InvalidIsmnException::invalidFormat($normalized);
        }

        $canonical = '9790'.$registrant.$item.$control;
        if (strlen($registrant) + strlen($item) !== 8 || strlen($registrant) !== self::registrantLength($canonical)) {
            throw InvalidIsmnException::invalidFormat($normalized);
        }

        return $canonical;
    }

    /** The caller supplies a structurally checked current value. */
    public static function registrantLength(#[\SensitiveParameter] string $value): int
    {
        return match ($value[4]) {
            '0' => 3,
            '1', '2', '3' => 4,
            '4', '5', '6' => 5,
            '7', '8' => 6,
            default => 7,
        };
    }
}
