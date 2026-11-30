<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BR;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

final class InvalidCnpjException extends InvalidNumberException
{
    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Brazilian CNPJ requires twelve uppercase ASCII letters or digits and two decimal controls, compact or printed as XX.XXX.XXX/XXXX-NN.');
    }

    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Brazilian CNPJ requires exactly fourteen characters.');
    }

    public static function invalidComponent(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidComponent, 'Brazilian CNPJ cannot be the all-zero value.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Brazilian CNPJ has invalid MOD11 control digits.');
    }
}
