<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\MY;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidNricException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'The NRIC must contain ASCII digits in compact or 6-2-4 form.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'The NRIC must contain 12 digits.');
    }

    public static function invalidDate(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidDate, 'The NRIC date positions must form a possible calendar date.');
    }

    protected function retainedInput(#[\SensitiveParameter] string $value): string
    {
        return '[redacted]';
    }
}
