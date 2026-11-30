<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO\Cnp\Exception;

use Stdnum\InvalidNumberException;
use Stdnum\RO\Cnp\Enum\InvalidCnpReason;

/**
 * Every CNP validation failure. Extends the base {@see InvalidNumberException},
 * which carries `public readonly string $value` and the typed
 * `public readonly \Stdnum\Contract\InvalidReason $reason` (the concrete value
 * is always an {@see InvalidCnpReason} case).
 */
class InvalidCnpException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): static
    {
        return new static($value, InvalidCnpReason::InvalidFormat, 'CNP has invalid format: must be exactly 13 numeric digits.');
    }

    public static function invalidGender(#[\SensitiveParameter] string $value, string $detail = ''): static
    {
        $msg = 'CNP has invalid gender digit (S).';
        if ($detail !== '') {
            $msg .= ' '.$detail;
        }

        return new static($value, InvalidCnpReason::InvalidGender, $msg);
    }

    public static function invalidDate(#[\SensitiveParameter] string $value, string $detail = ''): static
    {
        $msg = 'CNP has invalid birth date.';
        if ($detail !== '') {
            $msg .= ' '.$detail;
        }

        return new static($value, InvalidCnpReason::InvalidDate, $msg);
    }

    public static function invalidCounty(#[\SensitiveParameter] string $value, #[\SensitiveParameter] string $code): static
    {
        return new static($value, InvalidCnpReason::InvalidCounty, 'CNP has invalid county code JJ.');
    }

    public static function defunctCounty(#[\SensitiveParameter] string $value, #[\SensitiveParameter] string $code): static
    {
        return new static($value, InvalidCnpReason::DefunctCounty, 'CNP uses a defunct sector JJ (Bucharest sectors 7/8 abolished 4 August 1979).');
    }

    public static function invalidSequence(#[\SensitiveParameter] string $value): static
    {
        return new static($value, InvalidCnpReason::InvalidSequence, 'CNP has an out-of-range sequence NNN: the authority domain is 001-999 (000 is never assigned).');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): static
    {
        return new static($value, InvalidCnpReason::InvalidChecksum, 'CNP has invalid checksum digit.');
    }
}
