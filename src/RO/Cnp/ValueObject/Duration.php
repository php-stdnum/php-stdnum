<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO\Cnp\ValueObject;

final readonly class Duration
{
    public function __construct(
        #[\SensitiveParameter] public int $years,
        #[\SensitiveParameter] public int $months,
        #[\SensitiveParameter] public int $days,
    ) {
    }

    /**
     * @return array{years: int, months: int, days: int}
     */
    public function toArray(): array
    {
        return [
            'years' => $this->years,
            'months' => $this->months,
            'days' => $this->days,
        ];
    }
}
