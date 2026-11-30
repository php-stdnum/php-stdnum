<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\FR;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every NIR validation failure. Extends the base {@see InvalidNumberException}
 * and carries a {@see GenericInvalidReason}. Beyond the shared structural set
 * (length / format / checksum), the NIR has one component rule: INSEE fixes the
 * sex digit to 1 or 2 (docs/reference/fr.md#fr-nir-provenance), so any other first digit is InvalidComponent.
 * Its encoded date is deliberately not validated (docs/reference/fr.md#fr-nir-provenance), so there is no
 * InvalidDate.
 */
final class InvalidNirException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'NIR has an invalid format: 13 digits (only the 2-char department may be 2A/2B) plus 2 check digits.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'NIR has an invalid sex digit: the first digit must be 1 (male) or 2 (female) per INSEE — this class validates the RNIPP NIR only, not the provisional NIA (7/8), a distinct unsupported identifier.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'NIR has an invalid length: must be exactly 15 characters.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'NIR has invalid check digits.');
    }
}
