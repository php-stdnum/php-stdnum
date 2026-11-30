<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\LV;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Latvian personas kods validation failure. Extends the base
 * {@see InvalidNumberException} and carries a {@see GenericInvalidReason}: the
 * failure modes are all in the shared set (format / length / checksum / date), so
 * no LV-specific reason enum is introduced.
 *
 * For the old form's `ddmmyy` and century, a **component out of its domain** —
 * a day field that cannot
 * be a day because it marks a legal-entity code (first digit ≥ 4), or a seventh
 * digit outside the century-marker domain `{0,1,2}` — is `invalidComponent` (the
 * string is not a personal code at all). A **well-formed personal shape** whose
 * `ddmmyy` merely does not resolve — an impossible calendar date (e.g. month 13)
 * or a future date (future-date check) — is `invalidDate`. The new `3[2-9]` form has no
 * check digit and no date, so it never raises `invalidChecksum` or `invalidDate`.
 */
final class InvalidPersonasKodsException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Personas kods has an invalid format: must be 11 digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Personas kods has an invalid length: must be exactly 11 digits.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Personas kods has an invalid check digit.');
    }

    public static function invalidDate(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidDate, 'Personas kods does not encode a valid, non-future birth date.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'Personas kods has a component out of its domain: an impossible day '
            .'(a legal-entity code) or a seventh digit outside the century marker {0,1,2}.');
    }
}
