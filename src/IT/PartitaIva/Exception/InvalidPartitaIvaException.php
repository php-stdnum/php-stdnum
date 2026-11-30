<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IT\PartitaIva\Exception;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Partita IVA validation failure. Extends the base
 * {@see InvalidNumberException} and carries a {@see GenericInvalidReason}:
 * Partita IVA validates on the shared set only (length / format / checksum), so
 * no IT-specific reason enum is introduced. In particular
 * there is no `invalid_component` — the office code is not range-checked
 * (docs/reference/it.md#it-partita-iva-provenance).
 */
final class InvalidPartitaIvaException extends InvalidNumberException
{
    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Partita IVA has an invalid length: must be exactly 11 digits.');
    }

    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Partita IVA has an invalid format: must contain only digits.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Partita IVA has an invalid Luhn check digit.');
    }
}
