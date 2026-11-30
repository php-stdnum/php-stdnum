<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NO;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/** A structural D-number failure with bounded original input and safe text. */
final class InvalidDNummerException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Norwegian D-number requires ASCII digits without separators.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Norwegian D-number must contain exactly eleven digits.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'Norwegian D-number has an invalid transformed day or numeric calendar component.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Norwegian D-number has invalid control digits under the selected checksum policy.');
    }
}
