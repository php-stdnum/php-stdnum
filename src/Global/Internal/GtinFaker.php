<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use InvalidArgumentException;
use Stdnum\Support\Random;

/** @internal Bounded structural sampling, without GS1 allocation or product association. */
final class GtinFaker
{
    public static function build(#[\SensitiveParameter] int $width, #[\SensitiveParameter] Random $rng): string
    {
        if (! in_array($width, [8, 12, 13, 14], true)) {
            throw new InvalidArgumentException('GTIN construction requires a supported representation width.');
        }

        // For GTIN-14, 1..8 selects ordinary fixed-grouping-shaped indicators.
        // The remaining digits have no licensed prefix or existing base GTIN.
        $body = $width === 14 ? (string) $rng->nextInt(1, 8) : '';
        while (strlen($body) < $width - 1) {
            $body .= (string) $rng->nextInt(0, 9);
        }

        return $body.GtinChecksum::checkDigit($body);
    }
}
