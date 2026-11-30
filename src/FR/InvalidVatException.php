<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\FR;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every French VAT (n° TVA) validation failure. Carries a
 * {@see GenericInvalidReason}: the number validates on the shared set only
 * (format / length / checksum), so no FR-specific reason enum is introduced
 *.
 */
final class InvalidVatException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'French VAT has an invalid format: must be a 2-character key followed by a 9-digit SIREN.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'French VAT has an invalid length: must be exactly 11 characters (2-character key + 9-digit SIREN).');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'French VAT fails its checksum: the SIREN Luhn check or the numeric mod-97 key.');
    }
}
