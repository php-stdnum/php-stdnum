<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CH;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/** A marked Swiss VAT structural failure with a shared typed reason. */
final class InvalidVatException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Swiss VAT identifier has an invalid marked format.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Swiss VAT identifier must contain exactly nine numeric digits.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Swiss VAT identifier has an invalid UID modulo-11 control digit.');
    }
}
