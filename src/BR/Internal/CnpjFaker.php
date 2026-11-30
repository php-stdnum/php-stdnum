<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BR\Internal;

use Stdnum\Support\Random;

/** @internal Two explicit synthetic domains; no issuer allocation scheme is inferred. */
final class CnpjFaker
{
    public static function build(#[\SensitiveParameter] Random $rng, #[\SensitiveParameter] bool $alphanumeric = false): string
    {
        $alphabet = $alphanumeric ? '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ' : '0123456789';
        $body = '';
        for ($position = 0; $position < 12; $position++) {
            $body .= $alphabet[$rng->nextInt($alphanumeric && $position === 0 ? 10 : 0, strlen($alphabet) - 1)];
        }
        if ($body === '000000000000') {
            $body[11] = '1';
        }

        return $body.CnpjChecksum::digits($body);
    }
}
