<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use Stdnum\Global\InvalidOrcidException;

/** @internal ORCID production URI and bare forms; explicit tolerances in global.orcid. */
final class OrcidStructure
{
    /** Called after the original byte bound; retains every significant zero. */
    public static function normalize(#[\SensitiveParameter] string $value): string
    {
        $normalized = trim($value, " \t\n\r\v\f");
        if (str_starts_with($normalized, 'https://orcid.org/')) {
            if (preg_match('/\Ahttps:\/\/orcid\.org\/[0-9]{4}-[0-9]{4}-[0-9]{4}-[0-9]{3}[0-9X]\z/D', $normalized) !== 1) {
                throw InvalidOrcidException::invalidFormat($normalized);
            }
            $normalized = str_replace('-', '', substr($normalized, 18));
        } elseif (str_contains($normalized, '-')) {
            if (preg_match('/\A[0-9]{4}-[0-9]{4}-[0-9]{4}-[0-9]{3}[0-9Xx]\z/D', $normalized) !== 1) {
                throw InvalidOrcidException::invalidFormat($normalized);
            }
            $normalized = str_replace('-', '', $normalized);
        } elseif (preg_match('/\A[0-9]+[Xx]?\z/D', $normalized) !== 1) {
            throw InvalidOrcidException::invalidFormat($normalized);
        }
        if (strlen($normalized) !== 16) {
            throw InvalidOrcidException::invalidLength($normalized);
        }

        return strtr($normalized, ['x' => 'X']);
    }
}
