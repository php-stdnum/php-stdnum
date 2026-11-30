<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\EE;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidRegistrikoodException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Estonian organisation registration code requires ASCII digits without a prefix or separators.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Estonian organisation registration code requires exactly eight digits.');
    }

}
