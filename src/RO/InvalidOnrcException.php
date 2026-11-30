<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidOnrcException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'ONRC requires a complete county or national register number.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'The ONRC control digit is inconsistent.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'The ONRC register fields are inconsistent.');
    }

    protected function retainedInput(#[\SensitiveParameter] string $value): string
    {
        return '[redacted]';
    }
}
