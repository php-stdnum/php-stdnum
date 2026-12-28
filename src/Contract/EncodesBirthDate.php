<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Contract;

use DateTimeImmutable;

/**
 * A complete encoded birth date, unavailable on ambiguous or ineligible branches.
 * {@see \Stdnum\Semantic\CivilAge} and {@see \Stdnum\Semantic\PersonalRequirements}
 * read it and also accept a class of your own.
 */
interface EncodesBirthDate extends SemanticExtractor
{
    /** Civil date at midnight UTC, or null if the number does not give a complete one. */
    public function encodedBirthDate(): ?DateTimeImmutable;
}
