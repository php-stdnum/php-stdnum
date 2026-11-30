<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\DE;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidWknException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'WKN requires six uppercase ASCII letters or digits, excluding I and O, without separators.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'WKN requires exactly six ASCII characters.');
    }

}
