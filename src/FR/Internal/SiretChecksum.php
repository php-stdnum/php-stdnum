<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\FR\Internal;

use Stdnum\Algorithm\Luhn;

/** @internal Whole-number control; the caller separately validates the SIREN. */
final class SiretChecksum
{
    public static function isValid(#[\SensitiveParameter] string $value): bool
    {
        if (Luhn::isValid($value)) {
            return true;
        }

        // INSEE newsletter 16 (2013), La Poste outside its head office. Undated
        // ordinary-or-special applicability remains CORROBORATED (docs/reference/fr.md#fr-siret-provenance).
        // [CORROBORATED:fr-siret-laposte-undated-control]
        return str_starts_with($value, '356000000') && array_sum(str_split($value)) % 5 === 0;
    }
}
