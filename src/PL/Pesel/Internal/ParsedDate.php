<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\PL\Pesel\Internal;

use DateTimeImmutable;

/**
 * @internal
 *
 * The decoded birth date of a PESEL plus its (1-based) century.
 */
final readonly class ParsedDate
{
    public function __construct(
        #[\SensitiveParameter] public DateTimeImmutable $date,
        #[\SensitiveParameter] public int $century,
    ) {
    }
}
