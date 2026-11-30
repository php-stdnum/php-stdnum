<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\LV;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Latvian VAT (PVN) validation failure. Carries a {@see GenericInvalidReason}:
 * the number validates on the shared set (format / length / checksum), plus — for
 * the old personal form — a birth date that must be a real calendar date
 * (`InvalidComponent`, matching the oracle) and not in the future
 * (`InvalidDate`, the future-date rule). No LV-specific reason enum is introduced
 *.
 */
final class InvalidVatException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Latvian VAT has an invalid format: must be eleven digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Latvian VAT has an invalid length: must be eleven digits.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Latvian VAT fails its check digit.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'Latvian VAT has an invalid personal-code birth date (not a real calendar date).');
    }

    public static function invalidDate(#[\SensitiveParameter] string $value, string $detail = ''): self
    {
        return new self($value, GenericInvalidReason::InvalidDate, sprintf(
            'Latvian VAT has an invalid personal-code birth date%s',
            $detail === '' ? '.' : ': '.$detail,
        ));
    }
}
