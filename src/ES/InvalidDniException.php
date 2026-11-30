<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\ES;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every DNI/NIE validation failure. Extends the base {@see InvalidNumberException}
 * and carries a {@see GenericInvalidReason}: the DNI/NIE has no domain-specific
 * failure mode beyond the shared set (length / format / checksum), so no
 * ES-specific reason enum is introduced.
 */
final class InvalidDniException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'DNI/NIE has an invalid format: a DNI is 8 digits, a NIE is X/Y/Z followed by 7 digits, then a check letter.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'DNI/NIE has an invalid length: must be exactly 9 characters.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'DNI/NIE has an invalid control letter.');
    }
}
