<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BE;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Rijksregisternummer validation failure. Extends the base
 * {@see InvalidNumberException} and carries a {@see GenericInvalidReason}: the
 * RRN's failure modes are all in the shared set (length / format / component /
 * date / checksum), so no BE-specific reason enum is introduced.
 */
final class InvalidRrnException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Rijksregisternummer has an invalid format: must be 11 digits and not the all-zero value.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Rijksregisternummer has an invalid length: must be exactly 11 digits.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'Rijksregisternummer has an invalid month field: must be 00..12.');
    }

    public static function invalidCounter(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'Rijksregisternummer has an unassignable order number: TI000 assigns 001..997 (male) / 002..998 (female), so 000 and 999 are excluded.');
    }

    public static function invalidDate(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidDate, 'Rijksregisternummer encodes a birth date in the future.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Rijksregisternummer has an invalid check number (neither the 1900s nor the 2000s convention matches).');
    }
}
