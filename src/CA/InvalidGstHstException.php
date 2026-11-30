<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CA;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/** A complete GST/HST account format failure; no control or issuance decision. */
final class InvalidGstHstException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Canadian GST/HST program account has an invalid format: use decimal BN digits, RT and decimal reference digits in a complete compact or spaced account.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Canadian GST/HST program account requires nine BN digits, RT and four reference digits.');
    }
}
