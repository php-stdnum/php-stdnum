<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NL;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidBrinException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'The BRIN requires two decimal digits and two uppercase letters.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'The institutional BRIN has four positions.');
    }
}
