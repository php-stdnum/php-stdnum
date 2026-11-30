<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AU;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/** Structural TFN failures retain bounded original input with fixed safe messages. */
final class InvalidTfnException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Australian Tax File Number requires ASCII digits, optionally in complete space-separated groups.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Australian Tax File Number must contain exactly eight or nine digits.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'Australian Tax File Number cannot be an administrative reporting code or all-zero absence sentinel.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Australian Tax File Number has an invalid weighted modulo-eleven checksum.');
    }
}
