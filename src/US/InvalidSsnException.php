<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\US;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/** Every Social Security Number validation failure, with a shared typed reason. */
final class InvalidSsnException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Social Security Number must contain only ASCII digits after removing whitespace and hyphens.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Social Security Number must contain exactly nine digits.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'Social Security Number has a component outside its permitted range.');
    }
}
