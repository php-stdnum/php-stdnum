<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BG;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Bulgarian ЕГН (EGN) validation failure. Extends the base
 * {@see InvalidNumberException} and carries a {@see GenericInvalidReason}: the
 * EGN validates on the shared set (format / length / date / checksum), so no
 * BG-specific reason enum is introduced.
 *
 * `invalidDate` covers both a non-calendar date and the future-date case — a
 * checksum-valid EGN whose decoded birth date lies after `now` — following the
 * CZ / PESEL / CNP precedent (docs/reference/bg.md#bg-egn-provenance). python-stdnum labels a bad calendar date
 * `InvalidComponent` and does not future-check at all; both are deliberate
 * divergences documented in the corpus.
 */
final class InvalidEgnException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'EGN has an invalid format: must be 10 digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'EGN has an invalid length: must be exactly 10 digits.');
    }

    public static function invalidDate(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidDate, 'EGN does not encode a valid, non-future birth date (note: a foreigner\'s ЛНЧ carries no ЕГН birth date and is validated by Stdnum\BG\Vat, not this type).');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'EGN fails its weighted mod-11 check digit.');
    }
}
