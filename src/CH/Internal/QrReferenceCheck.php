<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CH\Internal;

/** @internal SIX QR-bill Annex B, recursive MOD10; input is an ASCII decimal body. */
final class QrReferenceCheck
{
    /** @var list<string> Annex B intermediate carry for each carry/digit pair. */
    private const array TRANSITIONS = [
        '0946827135',
        '9468271350',
        '4682713509',
        '6827135094',
        '8271350946',
        '2713509468',
        '7135094682',
        '1350946827',
        '3509468271',
        '5094682713',
    ];

    public static function digit(#[\SensitiveParameter] string $body): string
    {
        $carry = 0;
        for ($position = 0; $position < strlen($body); $position++) {
            $carry = (int) self::TRANSITIONS[$carry][(int) $body[$position]];
        }

        return (string) ((10 - $carry) % 10);
    }
}
