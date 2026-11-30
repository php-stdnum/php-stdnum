<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IT\CodiceFiscale\Internal;

use Stdnum\IT\CodiceFiscale\Enum\Sex;
use Stdnum\Support\BirthDate;

/**
 * @internal
 *
 * The birth-date and sex a {@see DateDecoder} recovers from a canonicalized
 * Codice Fiscale. `birthDate` is the shared {@see BirthDate} result (valid date,
 * or the violation the caller maps to InvalidDate); `sex` is always resolvable
 * from the day field.
 */
final class DecodedDate
{
    public function __construct(
        #[\SensitiveParameter] public readonly BirthDate $birthDate,
        #[\SensitiveParameter] public readonly Sex $sex,
    ) {
    }
}
