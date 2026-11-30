<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CA;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/** A CRA ITN format failure; no checksum or issuance decision is made. */
final class InvalidItnException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'CRA ITN has an invalid format: use ASCII digits without internal separators.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'CRA ITN format requires exactly nine digits.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'CRA ITN format requires the prefix 08 or 09.');
    }
}
