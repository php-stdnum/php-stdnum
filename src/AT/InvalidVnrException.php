<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AT;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Austrian Versicherungsnummer validation failure. Extends the base
 * {@see InvalidNumberException} and carries a {@see GenericInvalidReason}: the
 * failure modes are all in the shared set (format / length / component / checksum),
 * so no AT-specific reason enum is introduced.
 *
 * `invalidComponent` covers a leading `0` (the serial is `100`–`999`, so the first
 * digit is never zero) — python-stdnum folds this into `InvalidFormat`, the one
 * reason divergence (docs/reference/at.md#at-vnr-provenance). There is no date or checksum-optional case: the
 * date portion is deliberately not validated.
 */
final class InvalidVnrException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Versicherungsnummer has an invalid format: must be 10 digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Versicherungsnummer has an invalid length: must be exactly 10 digits.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'Versicherungsnummer has an invalid serial: the first digit must not be 0.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Versicherungsnummer has an invalid check digit.');
    }
}
