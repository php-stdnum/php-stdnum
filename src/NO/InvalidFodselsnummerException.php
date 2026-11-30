<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NO;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/** A structural fødselsnummer failure with bounded original input and safe text. */
final class InvalidFodselsnummerException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Norwegian national identity number requires ASCII digits without separators.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Norwegian national identity number must contain exactly eleven digits.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'Norwegian national identity number has an invalid numeric calendar component or identifier marker.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Norwegian national identity number has invalid control digits under the selected checksum policy.');
    }
}
