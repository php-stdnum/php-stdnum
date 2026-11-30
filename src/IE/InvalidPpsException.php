<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IE;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Irish PPS number validation failure. Extends the base
 * {@see InvalidNumberException} and carries a {@see GenericInvalidReason}: the
 * PPS number's failure modes are all in the shared set (format / length /
 * checksum), so no IE-specific reason enum is introduced.
 *
 * python-stdnum `ie/pps` rejects a wrong length as `InvalidFormat` (its single
 * regex fixes the length); we report a wrong length as
 * {@see GenericInvalidReason::InvalidLength} for granularity, matching the sibling
 * {@see Vat}. That reason divergence (same verdict) is documented in the corpus.
 */
final class InvalidPpsException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'PPS number has an invalid format: must be 7 digits, a check letter, and an optional second letter.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'PPS number has an invalid length: must be 8 or 9 characters.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'PPS number has an invalid mod-23 check letter.');
    }
}
