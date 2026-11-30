<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use InvalidArgumentException;
use Stdnum\Support\Fake;

/** @internal Local DE numeric WKN-shaped subset, never NNA issuance or reserved identities. */
final class IsinFaker
{
    public static function build(#[\SensitiveParameter] string $country, #[\SensitiveParameter] ?int $seed): string
    {
        if ($country !== 'DE') {
            throw new InvalidArgumentException('ISIN test generation supports only the exact DE country selector.');
        }
        $random = Fake::rng($seed);
        // WM's German formation is DE + 000 + six-character WKN + ISIN control.
        // Numeric WKN remain valid. The distribution is local sampling policy.
        $body = 'DE000'.str_pad((string) $random->nextInt(0, 999999), 6, '0', STR_PAD_LEFT);

        return $body.IsinChecksum::checkDigit($body);
    }
}
