<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\DK;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Danish CPR validation failure. Extends the base
 * {@see InvalidNumberException} and carries a {@see GenericInvalidReason}. The
 * CPR carries no enforced checksum (the mod-11 was abandoned in 2007), so its
 * only failure modes are length, format and date (a non-calendar or future birth
 * date); no `InvalidChecksum` is ever raised. A non-calendar date is reported as
 * {@see GenericInvalidReason::InvalidDate}, consistent with the other
 * date-bearing personal numbers; python-stdnum labels it `InvalidComponent`.
 */
final class InvalidCprException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'CPR has an invalid format: must be 10 digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'CPR has an invalid length: must be exactly 10 digits.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'Danish CPR carries sequence 0000, which falls outside every allocation interval CPR-kontoret publishes.');
    }

    public static function invalidDate(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidDate, 'CPR does not encode a valid, non-future birth date.');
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
