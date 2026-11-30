<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SI;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Slovenian EMŠO validation failure. Extends the base
 * {@see InvalidNumberException} and carries a {@see GenericInvalidReason}: the
 * EMŠO's failure modes are all in the shared set (format / length / date /
 * checksum), so no SI-specific reason enum is introduced.
 *
 * `invalidDate` covers both a non-calendar date and the future-date case;
 * python-stdnum reports a bad calendar date as `InvalidComponent` and never
 * future-checks — both divergences are documented in the corpus.
 */
final class InvalidEmsoException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'EMŠO has an invalid format: must be 13 digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'EMŠO has an invalid length: must be exactly 13 digits.');
    }

    public static function invalidDate(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidDate, 'EMŠO does not encode a valid, non-future birth date.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'EMŠO has an invalid mod-11 check digit.');
    }
}
