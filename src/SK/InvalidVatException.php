<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SK;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Slovak VAT (IČ DPH) validation failure. Carries a
 * {@see GenericInvalidReason}: the number is judged on the shared set (format and
 * length) — ten digits, no birth date and no enforced check digit (docs/reference/sk.md#sk-vat-authority-syntax-no-checkdigit) — so
 * no SK-specific reason enum is introduced.
 */
final class InvalidVatException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Slovak VAT has an invalid format: must be ten digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Slovak VAT has an invalid length: must be ten digits.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Slovak VAT is neither a valid birth number nor divisible by 11.');
    }
}
