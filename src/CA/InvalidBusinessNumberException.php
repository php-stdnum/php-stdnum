<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CA;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/** A Canadian BN format failure; no checksum or issuance decision is made. */
final class InvalidBusinessNumberException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Canadian Business Number has an invalid format: use ASCII digits without internal separators.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Canadian Business Number format requires exactly nine digits.');
    }
}
