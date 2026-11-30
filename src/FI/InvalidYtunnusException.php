<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\FI;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidYtunnusException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Finnish Business ID requires ASCII digits, compact or printed as NNNNNNN-T.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Finnish Business ID requires exactly eight digits.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Finnish Business ID has an invalid MOD11 control digit.');
    }
}
