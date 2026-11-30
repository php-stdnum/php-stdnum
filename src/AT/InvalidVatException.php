<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AT;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Austrian VAT (UID, Umsatzsteuer-Identifikationsnummer) validation
 * failure. Carries a {@see GenericInvalidReason}: the number validates on the
 * shared set only (format / length / checksum), so no AT-specific reason enum is
 * introduced.
 */
final class InvalidVatException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Austrian VAT has an invalid format: a leading U followed by eight digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Austrian VAT has an invalid length: must be U plus eight digits (nine characters).');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Austrian VAT fails its check digit.');
    }
}
