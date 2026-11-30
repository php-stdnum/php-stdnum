<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SE;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every samordningsnummer validation failure. Extends the base
 * {@see InvalidNumberException} and carries a {@see GenericInvalidReason}: the
 * samordningsnummer's failure modes are all in the shared set (length / format /
 * component / date / checksum), so no SE-specific reason enum is introduced
 *. A day field outside the coordination-number band `61..91` is an
 * ordinary personnummer (or garbage), reported as
 * {@see GenericInvalidReason::InvalidComponent} — exactly as {@see \Stdnum\BE\Bis}
 * reports a non-BIS month field.
 */
final class InvalidSamordningsnummerException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Samordningsnummer has an invalid format: expected 10 or 12 digits with an optional "-"/"+" separator before the last four.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Samordningsnummer has an invalid length: must be 10 or 12 digits.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'Samordningsnummer has an invalid day field: a coordination number carries the birth day raised by 60, so the field must be 61..91; a 01..31 field is an ordinary personnummer, not a samordningsnummer.');
    }

    public static function invalidDate(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidDate, 'Samordningsnummer does not encode a valid, non-future birth date (after subtracting 60 from the day field).');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Samordningsnummer has an invalid Luhn check digit.');
    }
}
