<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\PL;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidRegonException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Polish REGON requires ASCII decimal digits without internal separators.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Polish REGON requires nine entity digits or fourteen local-unit digits.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Polish REGON has an invalid entity or local-unit MOD11 control digit.');
    }
}
