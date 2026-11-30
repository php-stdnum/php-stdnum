<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BA;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidJibException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'The JIB requires ASCII digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'The JIB requires thirteen digits.');
    }

    protected function retainedInput(#[\SensitiveParameter] string $value): string
    {
        return '[redacted]';
    }
}
