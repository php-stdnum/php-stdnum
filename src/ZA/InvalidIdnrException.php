<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\ZA;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidIdnrException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'The ID must contain ASCII digits in compact or 6 4 3 form.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'The ID must contain 13 digits.');
    }

    public static function invalidDate(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidDate, 'The identity number contains an impossible calendar date.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'The population-register citizenship code is invalid.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'The identity number check digit is invalid.');
    }

    protected function retainedInput(#[\SensitiveParameter] string $value): string
    {
        return '[redacted]';
    }
}
