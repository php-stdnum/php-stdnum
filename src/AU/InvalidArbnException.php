<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AU;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/** Australian Registered Body Number validation failure with a generic typed reason. */
final class InvalidArbnException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Australian Registered Body Number has an invalid format: must contain only digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Australian Registered Body Number has an invalid length: must be exactly 9 digits.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Australian Registered Body Number has an invalid modified modulus 10 check digit.');
    }
}
