<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SE;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidOrgnrException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Swedish organisation number requires ASCII digits in an ordinary or 16-prefixed presentation.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Swedish organisation number requires ten digits or the twelve-digit 16-prefixed presentation.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'Swedish organisation number requires a third digit from two through nine.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Swedish organisation number has an invalid MOD10 control digit.');
    }
}
