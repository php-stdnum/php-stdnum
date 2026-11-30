<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\EE;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Estonian isikukood (IK) validation failure. Extends the base
 * {@see InvalidNumberException} and carries a {@see GenericInvalidReason}: the
 * isikukood's failure modes are all in the shared set (format / length /
 * component / date / checksum), so no EE-specific reason enum is introduced
 *.
 *
 * `invalidComponent` covers a leading digit outside `1`–`6` (which names no
 * century/sex). `invalidDate` covers both a non-calendar date and the future-date check
 * case; python-stdnum reports both a bad leading digit and a bad calendar date as
 * `InvalidComponent`, and never future-checks — both divergences are documented
 * in the corpus.
 */
final class InvalidIsikukoodException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Isikukood has an invalid format: must be 11 digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Isikukood has an invalid length: must be exactly 11 digits.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'Isikukood has an invalid leading digit: must be 1-6 (century + sex).');
    }

    public static function invalidDate(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidDate, 'Isikukood does not encode a valid, non-future birth date.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Isikukood has an invalid mod-11 check digit.');
    }
}
