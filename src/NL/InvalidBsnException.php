<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NL;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every BSN validation failure. Extends the base {@see InvalidNumberException}
 * and carries a {@see GenericInvalidReason}: the BSN has no domain-specific
 * failure mode beyond the shared set (length / format / checksum), so no
 * NL-specific reason enum is introduced.
 */
final class InvalidBsnException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'BSN has an invalid format: must be digits only and not the all-zero value.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'BSN has an invalid length: at most 9 digits (a shorter integer form is left-padded).');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'BSN fails the 11-test (elfproef).');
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
