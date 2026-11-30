<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\US;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/** Every Employer Identification Number validation failure, with a shared typed reason. */
final class InvalidEinException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Employer Identification Number must contain only ASCII digits after removing whitespace and hyphens.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Employer Identification Number must contain exactly nine digits.');
    }
}
