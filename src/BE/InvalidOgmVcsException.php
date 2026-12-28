<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BE;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidOgmVcsException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'OGM/VCS requires ASCII decimal digits, compact or printed as +++NNN/NNNN/NNNNN+++.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'OGM/VCS requires exactly 12 digits.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'OGM/VCS has an invalid modulo 97 control pair.');
    }
}
