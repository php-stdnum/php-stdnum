<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\FR\Internal;

use Stdnum\Algorithm\Luhn;
use Stdnum\Support\Random;

/** @internal Numeric-only structural construction; see fr.vat, French VAT keys and SIREN arithmetic. */
final class VatFaker
{
    /** One body draw, INSEE SIREN Luhn, then the corroborated VAT relation. */
    public static function build(#[\SensitiveParameter] Random $rng): string
    {
        // Initial 1..9 is a bounded sampling policy, not an allocation rule.
        $body = (string) $rng->nextInt(10_000_000, 99_999_999);
        $siren = $body.Luhn::checkDigit($body);
        $key = (12 + 3 * ((int) $siren % 97)) % 97;

        return sprintf('%02d', $key).$siren;
    }
}
