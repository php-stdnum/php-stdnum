<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\GR;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Greek VAT (ΑΦΜ, Αριθμός Φορολογικού Μητρώου / ΦΠΑ) validation failure.
 * Carries a {@see GenericInvalidReason}: the number validates on the shared set
 * only (format / length / checksum), so no GR-specific reason enum is introduced
 *.
 */
final class InvalidVatException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Greek VAT has an invalid format: must be nine digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Greek VAT has an invalid length: must be nine digits (an eight-digit form is left-padded).');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Greek VAT fails its check digit.');
    }
}
