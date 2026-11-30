<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global\Internal;

use InvalidArgumentException;
use Stdnum\Support\Random;

/** @internal Local mathematical GLN/SSCC sampling; no licensed prefix or assignment. */
final class Gs1KeyFaker
{
    public static function build(#[\SensitiveParameter] int $width, #[\SensitiveParameter] Random $rng): string
    {
        if (! in_array($width, [13, 18], true)) {
            throw new InvalidArgumentException('GS1 key construction requires a supported representation width.');
        }

        $body = '';
        while (strlen($body) < $width - 1) {
            $body .= (string) $rng->nextInt(0, 9);
        }

        return $body.Gs1KeyChecksum::checkDigit($body);
    }
}
