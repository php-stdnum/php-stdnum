<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\DE;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Steuerliche Identifikationsnummer (IdNr) validation failure. Extends the
 * base {@see InvalidNumberException} and carries a {@see GenericInvalidReason}:
 * the IdNr's failure modes are all in the shared set (length / format /
 * checksum), so no DE-specific reason enum is introduced. The
 * digit-frequency structural rule and the leading-zero rule both fail as
 * {@see GenericInvalidReason::InvalidFormat}, matching python-stdnum `de/idnr`.
 */
final class InvalidIdNrException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'IdNr has an invalid format: 11 digits, no leading zero, and exactly one digit repeated (twice or thrice) among the first ten.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'IdNr has an invalid length: must be exactly 11 digits.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'IdNr has an invalid ISO/IEC 7064 MOD 11,10 check digit.');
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
