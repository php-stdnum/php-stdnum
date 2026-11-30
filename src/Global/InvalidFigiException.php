<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidFigiException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'FIGI requires two permitted uppercase consonants, G, eight digits or consonants and a decimal control, without separators.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'FIGI requires exactly twelve ASCII characters.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'FIGI has an invalid character-based MOD10 checksum.');
    }
}
