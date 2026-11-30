<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AU\Internal;

use LogicException;
use Stdnum\Support\Random;

/** @internal Finite nine-digit structural specimens; no allocation claim. */
final class TfnFaker
{
    public static function build(#[\SensitiveParameter] Random $rng): string
    {
        $body = (string) $rng->nextInt(10_000_000, 99_999_999);
        $alternative = substr($body, 0, 7).(((int) $body[7] + 1) % 10);
        foreach ([$body, $alternative] as $candidate) {
            $check = TfnChecksum::checkDigit($candidate);
            if ($check !== null) {
                return $candidate.$check;
            }
        }

        // Changing the eighth digit by one (or wrapping nine to zero) changes
        // the residue: both candidates cannot require the unusable control ten.
        throw new LogicException('The bounded structural TFN construction has no decimal control.');
    }
}
