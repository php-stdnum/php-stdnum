<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BE;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every BIS-number validation failure. Extends the base
 * {@see InvalidNumberException} and carries a {@see GenericInvalidReason}: the
 * BIS's failure modes are all in the shared set (length / format / component /
 * date / checksum), so no BE-specific reason enum is introduced.
 */
final class InvalidBisException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'BIS number has an invalid format: must be 11 digits and not the all-zero value.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'BIS number has an invalid length: must be exactly 11 digits.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'BIS number has an invalid month field: a BIS carries a +20 (sex unknown) or +40 (sex known) offset, so the field must be 20..32 or 40..52; a 00..12 field is an ordinary RRN, not a BIS.');
    }

    public static function invalidDate(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidDate, 'BIS number encodes an impossible or future birth date.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'BIS number has an invalid check number (neither the 1900s nor the 2000s convention matches).');
    }
}
