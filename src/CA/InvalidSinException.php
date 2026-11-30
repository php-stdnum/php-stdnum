<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CA;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/** A structural SIN failure with bounded original input and fixed safe text. */
final class InvalidSinException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Canadian Social Insurance Number requires ASCII digits, optionally in complete 3-3-3 hyphen or space groups.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Canadian Social Insurance Number must contain exactly nine digits.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'Canadian Social Insurance Number cannot be the all-zero missing-number placeholder.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Canadian Social Insurance Number has an invalid Luhn check digit.');
    }
}
