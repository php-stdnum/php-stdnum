<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Contract;

use DateTimeImmutable;

/**
 * A type whose own documented convention prefers one of several supported
 * birth dates. The choice is an inference. The number does not state it.
 * Without a preferred member of the list, age limits still compare all candidates.
 */
interface InfersBirthDate extends EncodesBirthDateCandidates
{
    /** The preferred member of {@see birthDateCandidates()} at midnight UTC, or null without one. */
    public function inferredBirthDate(): ?DateTimeImmutable;
}
