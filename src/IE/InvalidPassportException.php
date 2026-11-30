<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IE;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidPassportException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Qualified Irish passport numbers require P or L, an uppercase ASCII letter and seven decimal digits, or historical S and six digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Qualified Irish passport numbers require seven or nine characters.');
    }

    protected function retainedInput(#[\SensitiveParameter] string $value): string
    {
        return '[redacted]';
    }
}
