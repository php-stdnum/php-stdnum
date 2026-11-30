<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\DE;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every German VAT (USt-IdNr.) validation failure. Carries a
 * {@see GenericInvalidReason}: the number validates on the shared set only
 * (format / length / checksum), so no DE-specific reason enum is introduced
 *.
 */
final class InvalidVatException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'German VAT has an invalid format: must contain only digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'German VAT has an invalid length: must be exactly 9 digits.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'German VAT has an invalid ISO 7064 Mod 11,10 check digit.');
    }

    /**
     * The value belongs to a real identifier class this library declares but does
     * not validate ({@see \Stdnum\Registry\UnsupportedIdentifiers}) — out of scope
     * is not malformed, and every public path reports it identically (docs/development/architecture.md#validation-and-typed-failures).
     */
    public static function unsupportedIdentifierClass(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::UnsupportedIdentifierClass, 'The value is a declared but unsupported identifier class: it is a real identifier this library does not model, not a malformed one. See Stdnum\\Registry\\UnsupportedIdentifiers.');
    }
}
