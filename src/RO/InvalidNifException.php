<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Romanian NIF validation failure. Carries a {@see GenericInvalidReason}:
 * the NIF validates on structure alone — there is no checksum, no date and no
 * county — so no NIF-specific reason enum is introduced.
 *
 * `InvalidComponent` is the reason for a value that is thirteen digits but whose
 * fixed positions are wrong (`C1 != 9`, or `C2..C4 != 000`). That is deliberately
 * distinct from `InvalidFormat`: the caller has a well-shaped number that is not
 * a NIF, and the most likely explanation is that it is a CNP.
 */
final class InvalidNifException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Romanian NIF has an invalid format: must be 13 digits.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Romanian NIF has an invalid length: a NIF is 13 digits.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'Romanian NIF does not carry the fixed 9000 prefix: the Romania TIN sheet requires C1 = 9 and C2..C4 = 0. A 13-digit value with a leading 1-8 is a CNP (Stdnum\RO\Cnp\Cnp), not a NIF.');
    }
}
