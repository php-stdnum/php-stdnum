<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidIsrcException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'ISRC requires two ASCII letters, three alphanumeric characters and seven decimal digits, with exact optional printed grouping.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'ISRC requires exactly twelve characters.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'ISRC has an unauthorized agency component, an excluded illustrative prefix or a restricted reference year.');
    }
}
