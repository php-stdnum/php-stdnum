<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CZ;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidIcoException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Czech IČO requires ASCII digits without a prefix or separators.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Czech IČO requires exactly eight digits.');
    }

}
