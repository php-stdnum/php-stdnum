<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\GB;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/** A National Insurance number failure with a shared typed reason. */
final class InvalidNinoException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'National Insurance number has an invalid format: two letters, six digits and a final letter are required.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'National Insurance number has an invalid length: must be exactly nine characters.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'National Insurance number has an invalid prefix or suffix.');
    }
}
