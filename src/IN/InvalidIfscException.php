<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IN;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidIfscException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'An IFSC requires four bank letters, a zero and six alphanumeric branch characters.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'An IFSC requires eleven characters.');
    }
}
