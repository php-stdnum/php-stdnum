<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\HU;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Hungarian adóazonosító jel validation failure. Extends the base
 * {@see InvalidNumberException} and carries a {@see GenericInvalidReason}: the
 * failure modes are all in the shared set (format / length / component / date /
 * checksum), so no HU-specific reason enum is introduced.
 *
 * `invalidComponent` covers a leading digit other than `8` (the natural-person
 * marker). `invalidChecksum` covers both a mismatched check digit and the
 * statutory "remainder 10 is unassignable" case (such a serial is never issued).
 * `invalidDate` is the future-date case only: the encoded days-since-1867 always
 * resolves to a real calendar date, so the sole date failure is a birth date in
 * the future.
 */
final class InvalidAdoazonositoException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Adóazonosító jel has an invalid format: must be 10 digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Adóazonosító jel has an invalid length: must be exactly 10 digits.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'Adóazonosító jel must begin with 8 (the natural-person marker).');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Adóazonosító jel has an invalid mod-11 check digit.');
    }

    public static function invalidDate(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidDate, 'Adóazonosító jel encodes a birth date in the future.');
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
