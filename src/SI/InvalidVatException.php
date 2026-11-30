<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SI;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Slovenian VAT (ID za DDV, davčna številka) validation failure. Carries a
 * {@see GenericInvalidReason}: the number validates on the shared set only
 * (format / length / checksum), so no SI-specific reason enum is introduced
 *. A leading-zero number is an `InvalidFormat` (FURS: the
 * first digit cannot be 0), and a base whose weighted remainder is 0 — for which
 * no check digit was ever issued — fails as `InvalidChecksum`.
 */
final class InvalidVatException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Slovenian VAT has an invalid format: must be eight digits, the first non-zero.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Slovenian VAT has an invalid length: must be eight digits.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Slovenian VAT fails its weighted mod-11 check.');
    }
}
