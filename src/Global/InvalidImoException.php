<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidImoException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'IMO ship identification requires ASCII decimal digits with an optional IMO label.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'IMO ship identification requires exactly seven canonical digits.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'IMO ship identification has an invalid weighted MOD 10 check digit.');
    }
}
