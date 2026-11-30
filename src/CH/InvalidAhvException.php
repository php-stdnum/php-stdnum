<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CH;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/** An AHV number failure with a shared typed reason. */
final class InvalidAhvException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'AHV number has an invalid format: only decimal digits with optional dots and whitespace are accepted.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'AHV number has an invalid length: must be exactly thirteen digits.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'AHV number has an invalid country prefix.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'AHV number has an invalid EAN-13 check digit.');
    }
}
