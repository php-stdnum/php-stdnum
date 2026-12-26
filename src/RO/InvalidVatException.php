<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Romanian VAT (CIF/CUI) validation failure. Carries a
 * {@see GenericInvalidReason}: the number validates on the shared set only
 * (format / length / checksum), so no RO-VAT-specific reason enum is introduced.
 * The distinct Romanian CNP is a separate number type with
 * its own reason enum ({@see \Stdnum\RO\Cnp\Enum\InvalidCnpReason}) — it is not a VAT
 * number.
 */
final class InvalidVatException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Romanian VAT has an invalid format: must be 2-10 digits with a non-zero leading digit.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Romanian VAT has an invalid length: a CIF/CUI is 2-10 digits.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Romanian VAT has an incorrect check digit.');
    }
}
