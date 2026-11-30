<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CH\Internal;

use Stdnum\Support\Random;

/** @internal Synthetic local reference, without assignment or nonassignment guarantees. */
final class QrReferenceFaker
{
    public static function build(#[\SensitiveParameter] Random $rng): string
    {
        $body = '';
        for ($position = 0; $position < 26; $position++) {
            $body .= (string) $rng->nextInt(0, 9);
        }
        // Keep a fixed draw count while excluding SIX's all-zero reference.
        if ($body === str_repeat('0', 26)) {
            $body[25] = '1';
        }

        return $body.QrReferenceCheck::digit($body);
    }
}
