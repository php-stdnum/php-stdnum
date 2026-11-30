<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\FI;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Finnish henkilötunnus (HETU) validation failure. Extends the base
 * {@see InvalidNumberException} and carries a {@see GenericInvalidReason}: the
 * HETU's failure modes are all in the shared set (length / format / date /
 * component / checksum), so no FI-specific reason enum is introduced.
 * The length is checked explicitly, before the fixed-shape format check
 * (docs/development/architecture.md#validation-and-typed-failures). A non-calendar date is reported as
 * {@see GenericInvalidReason::InvalidDate} (consistent with CNP/PESEL);
 * python-stdnum labels it `InvalidComponent`.
 */
final class InvalidHetuException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'HETU has an invalid format: must be DDMMYY + a century marker + a 3-digit individual number + a control character.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'HETU has an invalid length: must be eleven characters (DDMMYY + marker + three digits + control).');
    }

    public static function invalidDate(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidDate, 'HETU does not encode a valid, non-future birth date.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'HETU has an out-of-range individual number (must be 002-899, or 900-999 only when temporary numbers are allowed).');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'HETU has an invalid mod-31 control character.');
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
