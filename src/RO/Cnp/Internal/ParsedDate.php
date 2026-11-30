<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO\Cnp\Internal;

use DateTimeImmutable;
use Stdnum\RO\Cnp\Enum\Gender;

/**
 * @internal
 */
final readonly class ParsedDate
{
    public function __construct(
        #[\SensitiveParameter] public DateTimeImmutable $date,
        #[\SensitiveParameter] public ?Gender $gender,
        #[\SensitiveParameter] public int $century,
        #[\SensitiveParameter] public bool $isForeignResident,
        #[\SensitiveParameter] public bool $isHistorical,
    ) {
    }
}
