<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BG;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Bulgarian VAT (ДДС номер) validation failure. Carries a
 * {@see GenericInvalidReason}: the number validates on the shared set (format /
 * length / checksum) plus the embedded-date rule of the 10-digit EGN form, so no
 * BG-specific reason enum is introduced.
 *
 * `invalidDate` covers the sole future-date case: a 10-digit number that would be a
 * valid EGN (national identity / birth number) but for a birth date in the
 * future, and which is not also a valid PNF or "other" number. It maps to
 * {@see GenericInvalidReason::InvalidDate} following the CZ/PESEL/CNP precedent
 * (docs/reference/bg.md#bg-vat-provenance).
 */
final class InvalidVatException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Bulgarian VAT has an invalid format: must be 9 or 10 digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Bulgarian VAT has an invalid length: must be 9 or 10 digits.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Bulgarian VAT fails its check digit.');
    }

    public static function invalidDate(#[\SensitiveParameter] string $value, string $detail = ''): self
    {
        return new self($value, GenericInvalidReason::InvalidDate, sprintf(
            'Bulgarian VAT has an invalid EGN birth date%s',
            $detail === '' ? '.' : ': '.$detail,
        ));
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
