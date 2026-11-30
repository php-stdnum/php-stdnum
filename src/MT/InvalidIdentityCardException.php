<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\MT;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Maltese identity card number validation failure. Extends the base
 * {@see InvalidNumberException} and carries a {@see GenericInvalidReason}: the
 * failure modes are all in the shared set (format / length / component), so no
 * MT-specific reason enum is introduced.
 *
 * There is no checksum or date, so those reasons never arise. `invalidComponent`
 * covers a trailing letter outside the allowed set `{A, B, G, H, L, M, P, Z}` —
 * the number's one substantive constraint.
 */
final class InvalidIdentityCardException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Identity card number has an invalid format: must be digits followed by one letter.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Identity card number has an invalid length: must be 3 to 7 digits (canonically 7) before the letter.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'Identity card number must end in one of the letters A, B, G, H, L, M, P, Z.');
    }
}
