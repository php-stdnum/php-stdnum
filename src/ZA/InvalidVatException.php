<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\ZA;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidVatException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'The VAT registration number requires ASCII digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'The VAT registration number must contain ten digits.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'The VAT registration number has an invalid prefix.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'The VAT registration check digit does not match.');
    }

    protected function retainedInput(#[\SensitiveParameter] string $value): string
    {
        return '[redacted]';
    }
}
