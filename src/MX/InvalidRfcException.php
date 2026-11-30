<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\MX;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidRfcException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Mexican RFC requires an uppercase letter, Ñ or ampersand prefix, six date digits and a SAT three-character suffix.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Mexican RFC requires twelve or thirteen characters.');
    }

    public static function invalidDate(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidDate, 'Mexican RFC requires a month from 01 to 12 and a day from 01 to 31.');
    }
}
