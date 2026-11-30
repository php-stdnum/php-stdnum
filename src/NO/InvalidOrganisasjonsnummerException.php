<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NO;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/** An organisation-number failure with a shared typed reason. */
final class InvalidOrganisasjonsnummerException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Norwegian organisation number has an invalid format: only decimal digits and whitespace are accepted.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Norwegian organisation number has an invalid length: must be exactly nine digits.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Norwegian organisation number has an invalid mod-11 check digit.');
    }
}
