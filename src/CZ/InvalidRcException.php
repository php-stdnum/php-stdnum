<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CZ;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Czech rodné číslo (RČ) validation failure. Extends the base
 * {@see InvalidNumberException} and carries a {@see GenericInvalidReason}: the
 * RČ's failure modes are all in the shared set (length / format / date /
 * checksum / component), so no CZ-specific reason enum is introduced.
 * A nine-digit serial `000` is an inadmissible component
 * ({@see GenericInvalidReason::InvalidComponent}); an impossible decoded month or
 * a future date is {@see GenericInvalidReason::InvalidDate}. (Nine-digit numbers
 * are never "after the cutoff": `YY > 53` decodes to `18YY`, so every nine-digit
 * value is a valid-length pre-1954 birth.)
 */
final class InvalidRcException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Rodné číslo has an invalid format: must be 9 or 10 digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value, string $detail = 'must be 9 or 10 digits.'): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, sprintf(
            'Rodné číslo has an invalid length: %s',
            $detail,
        ));
    }

    public static function invalidDate(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidDate, 'Rodné číslo does not encode a valid, non-future birth date.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Rodné číslo is not divisible by 11.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value, string $detail = ''): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, sprintf(
            'Rodné číslo has an invalid component%s',
            $detail === '' ? '.' : ': '.$detail,
        ));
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
            'Czech rodné číslo',
        ));
    }
}
