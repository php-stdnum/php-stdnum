<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\FR;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidSirenException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'French SIREN has an invalid format: decimal digits or exact groups of three are required.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'French SIREN must contain exactly nine digits.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'French SIREN has an invalid Luhn control digit.');
    }
}
