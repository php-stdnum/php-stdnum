<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\GB;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/** A national GB structural VAT failure with the original bounded input. */
final class InvalidVatException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'National GB VAT has an invalid ASCII format or unsupported grouping.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'National GB VAT requires nine or twelve digits, or GD/HA followed by three digits.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'National GB VAT has a zero numeric core or is outside the supported historical GD/HA series.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'National GB VAT does not satisfy the supported MOD97 or MOD9755 control equation.');
    }

    public static function unsupportedIdentifierClass(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::UnsupportedIdentifierClass, 'XI identifies a separate Northern Ireland cross-border VAT context which this national GB type does not support.');
    }
}
