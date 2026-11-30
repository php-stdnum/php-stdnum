<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IT\CodiceFiscale\Exception;

use Stdnum\GenericInvalidReason;
use Stdnum\InvalidNumberException;

/**
 * Every Codice Fiscale validation failure. Extends the base
 * {@see InvalidNumberException} and carries a {@see GenericInvalidReason}: the CF
 * failure modes are all covered by the shared set (length / format / checksum /
 * date), so no IT-specific reason enum is introduced. An
 * unknown Belfiore place code is NOT a failure — it is a valid CF whose place
 * does not resolve offline (it.codice_fiscale, Vat and online verification).
 */
final class InvalidCodiceFiscaleException extends InvalidNumberException
{
    public static function invalidLength(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidLength, 'Codice Fiscale has an invalid length: a personal code must be exactly 16 characters.');
    }

    public static function invalidFormat(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidFormat, 'Codice Fiscale has an invalid format.');
    }

    public static function invalidChecksum(#[\SensitiveParameter] string $value): self
    {
        return new self($value, GenericInvalidReason::InvalidChecksum, 'Codice Fiscale has an invalid control character.');
    }

    public static function invalidDate(#[\SensitiveParameter] string $value, string $detail = ''): self
    {
        $msg = 'Codice Fiscale has an invalid birth date.';
        if ($detail !== '') {
            $msg .= ' '.$detail;
        }

        return new self($value, GenericInvalidReason::InvalidDate, $msg);
    }
}
