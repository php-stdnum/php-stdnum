<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\EU;

use Stdnum\Contract\InvalidReason;
use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every EU VAT dispatch failure. The dispatcher validates the country prefix
 * and then delegates to the national validator, so its reasons are either
 * dispatch-level ({@see GenericInvalidReason::InvalidFormat} for a missing/
 * malformed prefix, {@see GenericInvalidReason::InvalidComponent} for a prefix
 * that maps to no supported member state) or the national validator's own
 * reason, propagated verbatim through {@see self::national()}.
 */
final class InvalidVatException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'EU VAT has an invalid format: expected a two-letter country prefix followed by the national number.');
    }

    public static function unsupportedCountry(#[\SensitiveParameter] string $value, #[\SensitiveParameter] string $prefix): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'EU VAT carries a country prefix for which no VAT validator is registered.');
    }

    /**
     * The prefix routed to a national validator, which rejected the number;
     * the national reason is carried through unchanged.
     */
    public static function national(#[\SensitiveParameter] string $value, InvalidReason $reason): self
    {
        return new self($value, $reason, 'EU VAT has an invalid national number; see the carried reason for the cause.');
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
