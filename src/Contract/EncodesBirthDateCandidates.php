<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Contract;

use DateTimeImmutable;

/**
 * A complete set of civil dates supported by the encoding, without a century guess.
 *
 * {@see \Stdnum\Semantic\PersonalRequirements} compares every date in this list.
 * With `allowInferredBirthDate`, an age limit can use a preferred member
 * supplied by {@see InfersBirthDate}. Without one it still uses the entire list.
 * If `encodedBirthDate()` returns a date, the list contains only that date.
 */
interface EncodesBirthDateCandidates extends EncodesBirthDate
{
    /** @return list<DateTimeImmutable> All readings at midnight UTC, or [] if no exhaustive set is available. */
    public function birthDateCandidates(): array;
}
