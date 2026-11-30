<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CH;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/** A Swiss UID structural failure with a shared typed reason. */
final class InvalidUidException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Swiss UID has an invalid format: use CHE and digits or the official dotted grouping.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Swiss UID has an invalid length: exactly nine digits must follow CHE.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Swiss UID has an invalid modulo-11 control digit.');
    }
}
