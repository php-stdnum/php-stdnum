<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\GB;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/** A structural UTR failure retaining the original bounded input. */
final class InvalidUtrException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'UTR requires ASCII digits, optional visual spaces and at most one leading or trailing K.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'UTR core must contain exactly ten digits.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'UTR has an invalid leading control digit under the supported HMRC equation.');
    }

    public static function unsupportedPresentation(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::UnsupportedIdentifierClass, 'Thirteen-digit tax-service presentations are unsupported; their extra components are not interpreted as a ten-digit UTR core.');
    }
}
