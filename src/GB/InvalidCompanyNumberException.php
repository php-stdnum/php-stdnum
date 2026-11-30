<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\GB;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/** A Companies House representation failure carrying a shared typed reason. */
final class InvalidCompanyNumberException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Companies House registration number has an invalid format: only ASCII letters and digits are accepted.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Companies House registration number must have eight characters, or one to eight digits before numeric padding.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'Companies House registration number has an unsupported prefix or suffix structure.');
    }
}
