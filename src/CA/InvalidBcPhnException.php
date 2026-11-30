<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CA;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidBcPhnException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'The PHN contains an unsupported spelling.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'The PHN requires ten decimal positions.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'A British Columbia PHN starts with 9.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'The PHN control digit does not match.');
    }

    protected function retainedInput(#[\SensitiveParameter] string $value): string
    {
        return '[redacted]';
    }
}
