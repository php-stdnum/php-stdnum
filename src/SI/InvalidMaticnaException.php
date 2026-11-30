<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SI;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidMaticnaException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Slovenian business register number requires seven entity digits or ten positions with a numeric or letter unit reference.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Slovenian business register number requires seven or ten positions.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Slovenian business register number has an invalid MOD11 control digit.');
    }
}
