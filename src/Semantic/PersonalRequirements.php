<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Semantic;

use DateTimeImmutable;
use InvalidArgumentException;
use Stdnum\Contract\EncodesBirthDate;
use Stdnum\Contract\EncodesBirthDateCandidates;
use Stdnum\Contract\EncodesSex;
use Stdnum\Contract\InfersBirthDate;
use Stdnum\Contract\Validator;
use Stdnum\Support\Clock;

/** Optional comparisons on decoded fields. A known mismatch takes precedence over missing data. */
final readonly class PersonalRequirements
{
    /** Null for the strict default. Older serialized rules omit this field. */
    private ?true $inferred;

    /**
     * Without `at`, every comparison uses the day of its validation.
     *
     * With several supported birth dates, a comparison needs the same answer for
     * all of them. `allowInferredBirthDate` lets the age limits use the date that
     * the type itself prefers ({@see InfersBirthDate}). It never confirms an exact
     * date.
     *
     * @throws InvalidArgumentException without any requirement, or for negative or inverted age bounds.
     */
    public function __construct(
        private ?DateTimeImmutable $at = null,
        private ?int $minAge = null,
        private ?int $maxAge = null,
        #[\SensitiveParameter] private ?DateTimeImmutable $birthDate = null,
        #[\SensitiveParameter] private ?EncodedSex $sex = null,
        bool $allowInferredBirthDate = false,
    ) {
        if ($minAge === null && $maxAge === null && $birthDate === null && $sex === null) {
            throw new InvalidArgumentException('Supply at least one personal requirement.');
        }
        if (($minAge ?? 0) < 0 || ($maxAge !== null && $maxAge < ($minAge ?? 0))) {
            throw new InvalidArgumentException('Age bounds must be non-negative and in ascending order.');
        }
        $this->inferred = $allowInferredBirthDate ? true : null;
    }

    /** The comparison day, or the current UTC time for a rule without one. */
    public function reference(): DateTimeImmutable
    {
        return Clock::now($this->at);
    }

    /**
     * Null means that every requested comparison succeeded.
     *
     * @param ?DateTimeImmutable $now The day for a rule without its own, by default the current UTC day.
     */
    public function failure(#[\SensitiveParameter] Validator $identifier, ?DateTimeImmutable $now = null): ?RequirementFailure
    {
        $unavailable = false;
        if ($this->sex !== null) {
            $actual = $identifier instanceof EncodesSex ? $identifier->encodedSex() : null;
            if ($actual !== null && $actual !== $this->sex) {
                return RequirementFailure::Mismatch;
            }
            $unavailable = $actual === null;
        }
        if ($this->birthDate !== null || $this->minAge !== null || $this->maxAge !== null) {
            if (!$identifier instanceof EncodesBirthDate) {
                return RequirementFailure::Unavailable;
            }
            $result = $this->dateResult($this->dates($identifier), $this->at ?? Clock::now($now));
            if ($result !== null) {
                return $result;
            }
        }

        return $unavailable ? RequirementFailure::Unavailable : null;
    }

    /** @return list<DateTimeImmutable> */
    private function dates(#[\SensitiveParameter] EncodesBirthDate $identifier): array
    {
        if (! $identifier instanceof EncodesBirthDateCandidates) {
            $date = $identifier->encodedBirthDate();

            return $date === null ? [] : [$date];
        }

        $dates = $identifier->birthDateCandidates();
        if (isset($this->inferred) && $this->birthDate === null && $identifier instanceof InfersBirthDate) {
            $preferred = $identifier->inferredBirthDate();
            foreach ($dates as $date) {
                // An application can return a separate object for the same date.
                if ($date == $preferred) {
                    return [$date];
                }
            }
        }

        return $dates;
    }

    /** @param list<DateTimeImmutable> $dates */
    private function dateResult(#[\SensitiveParameter] array $dates, DateTimeImmutable $at): ?RequirementFailure
    {
        if ($dates === []) {
            return RequirementFailure::Unavailable;
        }

        $first = $this->compareDate($dates[0], $at);
        foreach (array_slice($dates, 1) as $date) {
            if ($this->compareDate($date, $at) !== $first) {
                return RequirementFailure::Unavailable;
            }
        }

        return $first;
    }

    private function compareDate(#[\SensitiveParameter] DateTimeImmutable $birth, DateTimeImmutable $at): ?RequirementFailure
    {
        if ($this->birthDate !== null && date_format($birth, 'Y-m-d') !== date_format($this->birthDate, 'Y-m-d')) {
            return RequirementFailure::Mismatch;
        }
        if ($this->minAge === null && $this->maxAge === null) {
            return null;
        }
        $age = CivilAge::fromDate($birth, $at);
        if ($age === null) {
            return RequirementFailure::Unavailable;
        }
        if (($this->minAge !== null && $age < $this->minAge) || ($this->maxAge !== null && $age > $this->maxAge)) {
            return RequirementFailure::Mismatch;
        }

        return null;
    }

    /** @return array{} */
    public function __debugInfo(): array
    {
        return [];
    }
}
