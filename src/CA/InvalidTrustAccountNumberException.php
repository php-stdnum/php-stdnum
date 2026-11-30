<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CA;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/** A CRA trust account lexical failure with a shared typed reason. */
final class InvalidTrustAccountNumberException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'CRA trust account number has an invalid format: use T followed by eight ASCII digits, optionally grouped as T##-####-##.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'CRA trust account number has an invalid length: T must be followed by exactly eight digits.');
    }
}
