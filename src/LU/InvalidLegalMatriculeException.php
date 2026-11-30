<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\LU;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every legal-person matricule validation failure. Extends the base
 * {@see InvalidNumberException} and carries a {@see GenericInvalidReason}: the
 * number's failure modes are all in the shared set (length / format / component),
 * so no LU-specific reason enum is introduced. A legal-form code
 * (positions 5–6) outside `20..99` is reported as
 * {@see GenericInvalidReason::InvalidComponent} — it marks either the historical
 * natural-person matricule (month `01..12` there) or garbage, not a legal person.
 * A check-digit mismatch is deliberately NOT a failure mode: an unmatched series
 * resolves to {@see LegalMatriculeSeries::Unverified} and is accepted rather than
 * rejected, so no legitimate holder is false-negatived (docs/reference/lu.md#lu-legal-matricule-check-series).
 */
final class InvalidLegalMatriculeException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Luxembourg legal-person matricule has an invalid format: must be 11 digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Luxembourg legal-person matricule has an invalid length: must be exactly 11 digits.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'Luxembourg legal-person matricule has an invalid legal-form code: positions 5-6 must be 20..99; a 01..12 there is the historical natural-person matricule, not a legal person.');
    }
}
