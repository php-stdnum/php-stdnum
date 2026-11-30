<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AU;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/** Australian Company Number validation failure with a generic typed reason. */
final class InvalidAcnException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Australian Company Number has an invalid format: must contain only digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Australian Company Number has an invalid length: must be exactly 9 digits.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Australian Company Number has an invalid modified modulus 10 check digit.');
    }
}
