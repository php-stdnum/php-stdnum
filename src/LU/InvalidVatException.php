<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\LU;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Luxembourg VAT (n° TVA) validation failure. Carries a
 * {@see GenericInvalidReason}: the number validates on the shared set only
 * (format / length / checksum), so no LU-specific reason enum is introduced
 *.
 */
final class InvalidVatException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Luxembourg VAT has an invalid format: must be eight digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Luxembourg VAT has an invalid length: must be eight digits.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Luxembourg VAT fails its mod-89 check.');
    }
}
