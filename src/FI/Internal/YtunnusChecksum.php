<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\FI\Internal;

use InvalidArgumentException;
use Stdnum\Algorithm\Weighted;

/** @internal Finlex 288/2001 section 3; Vero v2.0 section 1.1, Business ID only. */
final class YtunnusChecksum
{
    /** Seven body positions; remainder 1 has no decimal control. */
    private const WEIGHTS = [7, 9, 10, 5, 8, 4, 2];

    public static function digit(#[\SensitiveParameter] string $body): ?string
    {
        if (strlen($body) !== 7 || ! ctype_digit($body)) {
            throw new InvalidArgumentException('Finnish Business ID control requires a seven-digit ASCII body.');
        }
        $remainder = Weighted::sum($body, self::WEIGHTS) % 11;

        return match ($remainder) {
            0 => '0',
            1 => null,
            default => (string) (11 - $remainder),
        };
    }
}
