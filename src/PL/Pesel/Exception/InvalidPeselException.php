<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\PL\Pesel\Exception;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every PESEL validation failure. Extends the base {@see InvalidNumberException}
 * and carries a {@see GenericInvalidReason}: PESEL has no domain-specific
 * failure mode beyond the shared set (length / format / date / checksum), so no
 * PL-specific reason enum is introduced.
 */
final class InvalidPeselException extends InvalidNumberException
{
    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'PESEL has an invalid length: must be exactly 11 digits.');
    }

    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'PESEL has an invalid format: must contain only digits.');
    }

    public static function invalidDate(#[\SensitiveParameter] string $value, string $detail = ''): self
    {
        $msg = 'PESEL has an invalid birth date.';
        if ($detail !== '') {
            $msg .= ' '.$detail;
        }

        return new self($value, GenericInvalidReason::InvalidDate, $msg);
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'PESEL has an invalid check digit.');
    }
}
