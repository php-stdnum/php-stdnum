<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IN\Internal;

/**
 * Documented UIN/ONP envelope only; no country or allocation inference.
 *
 * @internal
 */
final class GstinUin
{
    public static function matches(#[\SensitiveParameter] string $value): bool
    {
        $normalized = strtoupper(trim($value, " \t\n\r\v\f"));

        return preg_match('/\A[0-9]{4}[A-Z]{3}[0-9]{5}(?:UIN|ONP)\z/D', $normalized) === 1;
    }
}
