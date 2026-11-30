<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CZ;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Czech VAT (DIČ, Daňové identifikační číslo) validation failure. Carries a
 * {@see GenericInvalidReason}: the three forms validate on the shared set
 * (format / length / checksum) plus the embedded-date rule of the birth-number
 * form, so no CZ-specific reason enum is introduced.
 *
 * `invalidDate` covers the birth-number (RČ) form only: a decoded (year, month,
 * day) triple that is not a real calendar date, or one that lies in the future
 * (future-date check). Following the PESEL/CNP precedent, both map to the single
 * {@see GenericInvalidReason::InvalidDate} — the library treats python-stdnum's
 * `InvalidComponent`-for-a-bad-date as non-authoritative on reason taxonomy
 * (docs/reference/cz.md#cz-vat-provenance).
 */
final class InvalidVatException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Czech VAT has an invalid format: must be 8, 9 or 10 digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value, string $detail = 'must be 8, 9 or 10 digits.'): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, sprintf(
            'Czech VAT has an invalid length: %s',
            $detail,
        ));
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Czech VAT fails its check digit.');
    }

    public static function invalidDate(#[\SensitiveParameter] string $value, string $detail = ''): self
    {
        return new self($value, GenericInvalidReason::InvalidDate, sprintf(
            'Czech VAT has an invalid birth date%s',
            $detail === '' ? '.' : ': '.$detail,
        ));
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value, string $detail = ''): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, sprintf(
            'Czech VAT has an invalid RČ component%s',
            $detail === '' ? '.' : ': '.$detail,
        ));
    }
}
