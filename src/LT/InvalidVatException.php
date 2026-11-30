<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\LT;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Lithuanian VAT (PVM) validation failure. Carries a
 * {@see GenericInvalidReason}: the number validates on the shared set only
 * (format / length / checksum), so no LT-specific reason enum is introduced
 *.
 */
final class InvalidVatException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Lithuanian VAT has an invalid format: must be nine or twelve digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Lithuanian VAT has an invalid length: must be nine or twelve digits.');
    }

    /**
     * The penultimate digit is the PVM index and must be `1` (VMI order VA-46
     * sec. 37-39; i.MAS-MMIS v5.0 error 32005) — a structural component, so it is
     * reported as such rather than as a checksum failure.
     */
    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'Lithuanian VAT has an invalid PVM index: the penultimate digit must be "1".');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Lithuanian VAT fails its two-stage mod-11 check.');
    }
}
