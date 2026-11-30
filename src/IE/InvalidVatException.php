<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IE;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Irish VAT (VAT / tax reference number) validation failure. Carries a
 * {@see GenericInvalidReason}: the number validates on the shared set only
 * (format / length / checksum), so no IE-specific reason enum is introduced
 *.
 */
final class InvalidVatException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Irish VAT has an invalid format: seven digits and one or two check letters, '.
            'or an old-style number with a letter or +/* in second position.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Irish VAT has an invalid length: must be eight or nine characters.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Irish VAT has a check letter that fails its mod-23 calculation.');
    }
}
