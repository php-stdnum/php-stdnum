<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SK;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Slovak rodné číslo (RČ) validation failure. Extends the base
 * {@see InvalidNumberException} and carries a {@see GenericInvalidReason}: the
 * RČ's failure modes are all in the shared set (length / format / date /
 * checksum), so no SK-specific reason enum is introduced. A 9-digit
 * number encoding a birth after the 1954 cutoff is reported as
 * {@see GenericInvalidReason::InvalidLength} (matching python-stdnum `sk/rc`); a
 * non-calendar or future date is {@see GenericInvalidReason::InvalidDate}.
 */
final class InvalidRcException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Rodné číslo has an invalid format: must be 9 or 10 digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value, string $detail = 'must be 9 or 10 digits.'): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, sprintf(
            'Rodné číslo has an invalid length: %s',
            $detail,
        ));
    }

    public static function invalidDate(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidDate, 'Rodné číslo does not encode a valid, non-future birth date.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Rodné číslo has an invalid mod-11 check digit.');
    }
}
