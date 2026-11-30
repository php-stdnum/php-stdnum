<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CY;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Cypriot VAT (Αριθμός Εγγραφής Φ.Π.Α.) validation failure. Carries a
 * {@see GenericInvalidReason}: the number validates on the shared set only
 * (format / length / check letter), so no CY-specific reason enum is introduced
 *. A wrong trailing letter — or a trailing digit where a
 * letter is expected — fails as `InvalidChecksum`.
 */
final class InvalidVatException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Cypriot VAT has an invalid format: must be eight digits and a check letter.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Cypriot VAT has an invalid length: must be eight digits and a check letter.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Cypriot VAT has the wrong check letter.');
    }
}
