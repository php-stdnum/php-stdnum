<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Postal\Internal;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;
use Stdnum\Support\InputBound;

/** @internal Postal administrations whose country prefix is part of their unseparated national field. */
final class PrefixedPostalCode
{
    /** @param class-string<InvalidNumberException> $exception */
    public static function compact(
        #[\SensitiveParameter] string $value,
        #[\SensitiveParameter] string $prefix,
        int $digitCount,
        string $exception,
    ): string {
        if (InputBound::exceeds($value)) {
            throw $exception::inputTooLarge($value);
        }
        $upper = strtoupper($value);
        if (! str_starts_with($upper, $prefix) || preg_match('/\A[0-9]+\z/D', substr($upper, strlen($prefix))) !== 1) {
            throw new $exception($value, GenericInvalidReason::InvalidFormat, 'The postal code requires its country prefix followed by ASCII digits.');
        }
        if (strlen($upper) !== strlen($prefix) + $digitCount) {
            throw new $exception($value, GenericInvalidReason::InvalidLength, 'The numeric part of the postal code has the wrong length.');
        }

        return $upper;
    }
}
