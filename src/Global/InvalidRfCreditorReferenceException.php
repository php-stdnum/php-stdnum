<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Global;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidRfCreditorReferenceException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'RF Creditor Reference requires RF, two ASCII decimal control digits and an ASCII alphanumeric reference, compact or grouped in fours.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'RF Creditor Reference requires 5 to 25 characters, including a reference of 1 to 21 characters.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'RF Creditor Reference has an invalid ISO 7064 MOD 97-10 checksum.');
    }
}
