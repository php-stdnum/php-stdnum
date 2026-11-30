<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\PL;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Polish VAT (NIP) validation failure. Carries a
 * {@see GenericInvalidReason}: the number validates on the shared set only
 * (format / length / checksum), so no PL-specific reason enum is introduced
 *.
 */
final class InvalidVatException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Polish VAT has an invalid format: must contain only digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Polish VAT has an invalid length: must be exactly 10 digits.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Polish VAT has an invalid NIP checksum (weighted mod 11).');
    }
}
