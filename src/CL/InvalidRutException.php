<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CL;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidRutException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'RUT requires decimal body digits and a decimal or K verifier.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'RUT requires one to eight body digits and one verifier.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'RUT requires a positive body.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'RUT has an invalid verifier.');
    }

    protected function retainedInput(#[\SensitiveParameter] string $value): string
    {
        return '[redacted]';
    }
}
