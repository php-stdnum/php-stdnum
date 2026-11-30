<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\LT;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Lithuanian asmens kodas (AK) validation failure. Extends the base
 * {@see InvalidNumberException} and carries a {@see GenericInvalidReason}: the
 * asmens kodas's failure modes are all in the shared set (format / length /
 * component / date / checksum), so no LT-specific reason enum is introduced
 *.
 *
 * `invalidComponent` covers a leading digit of `0` (which names no century and
 * is not the `9` serial code). `invalidDate` covers both a non-calendar date and
 * the future-date case; python-stdnum reports a bad calendar date as
 * `InvalidComponent` and never future-checks — both divergences are documented
 * in the corpus.
 */
final class InvalidAsmensKodasException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Asmens kodas has an invalid format: must be 11 digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Asmens kodas has an invalid length: must be exactly 11 digits.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'Asmens kodas has an invalid leading digit: must be 1-8 (century + sex) or 9 (serial code).');
    }

    public static function invalidDate(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidDate, 'Asmens kodas does not encode a valid, non-future birth date.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Asmens kodas has an invalid mod-11 check digit.');
    }

    /**
     * The value belongs to a real identifier class this library declares but does
     * not validate ({@see \Stdnum\Registry\UnsupportedIdentifiers}). Out of scope
     * is not the same as malformed, and every public path says so identically
     * (docs/development/architecture.md#validation-and-typed-failures).
     */
    public static function unsupportedIdentifierClass(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::UnsupportedIdentifierClass, sprintf(
            'The value is a declared but unsupported identifier class for %s: it is not malformed, it is out of this type\'s scope. See Stdnum\\Registry\\UnsupportedIdentifiers.',
            'Lithuanian asmens kodas',
        ));
    }
}
