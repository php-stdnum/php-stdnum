<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\EU;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidEoriException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'EORI requires a two-letter issuer and an ASCII graphic body without spaces; GB/XI bodies require digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'EORI requires 1 to 15 national characters; GB/XI require 12 to 15 digits.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'EORI requires a supported EU issuer, GB or XI prefix.');
    }
}
