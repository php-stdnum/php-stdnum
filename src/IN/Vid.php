<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IN;

use Stdnum\Algorithm\Verhoeff;
use Stdnum\GenericInvalidReason;

/** Transient, offline structural check for UIDAI's Aadhaar Virtual ID (docs/reference/in.md#in-vid-non-storage). */
final class Vid
{
    private function __construct()
    {
    }

    public static function check(#[\SensitiveParameter] string $value): ?GenericInvalidReason
    {
        if (strlen($value) !== 16) {
            return GenericInvalidReason::InvalidLength;
        }

        if (strspn($value, '0123456789') !== 16) {
            return GenericInvalidReason::InvalidFormat;
        }

        return Verhoeff::isValid($value) ? null : GenericInvalidReason::InvalidChecksum;
    }
}
