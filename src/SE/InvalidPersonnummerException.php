<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SE;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every personnummer validation failure. Extends the base
 * {@see InvalidNumberException} and carries a {@see GenericInvalidReason}: the
 * personnummer's failure modes are all in the shared set (length / format /
 * date / checksum), so no SE-specific reason enum is introduced. A
 * non-calendar date (month 13, February 31) is reported as {@see
 * GenericInvalidReason::InvalidDate}, consistent with the other date-bearing
 * personal numbers (CNP, PESEL); python-stdnum labels it `InvalidComponent`.
 */
final class InvalidPersonnummerException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Personnummer has an invalid format: expected 10 or 12 digits with an optional "-"/"+" separator before the last four.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Personnummer has an invalid length: must be 10 or 12 digits.');
    }

    public static function invalidDate(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidDate, 'Personnummer does not encode a valid, non-future birth date.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'Swedish personnummer carries individual number 000: SKV 704 allocates from "något av talen 001-999".');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Personnummer has an invalid Luhn check digit.');
    }
}
