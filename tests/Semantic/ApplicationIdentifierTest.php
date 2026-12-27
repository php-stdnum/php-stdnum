<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\EncodesBirthDate;
use Stdnum\Contract\EncodesBirthDateCandidates;
use Stdnum\Contract\EncodesSex;
use Stdnum\Contract\Validator;
use Stdnum\Semantic\CivilAge;
use Stdnum\Semantic\EncodedSex;
use Stdnum\Semantic\PersonalRequirements;
use Stdnum\Semantic\RequirementFailure;

/** A number that an application issues itself. The registry does not list it. */
final readonly class ApplicationMemberNumber implements EncodesBirthDate, EncodesSex, Validator
{
    public function __construct(private ?DateTimeImmutable $birthDate, private ?EncodedSex $sex)
    {
    }

    public function value(): string
    {
        return 'M-1';
    }

    public function compact(): string
    {
        return 'M1';
    }

    public function encodedBirthDate(): ?DateTimeImmutable
    {
        return $this->birthDate;
    }

    public function encodedSex(): ?EncodedSex
    {
        return $this->sex;
    }
}

/** The same kind of number with a short year that leaves the listed dates open. */
final readonly class ApplicationShortYearNumber implements EncodesBirthDateCandidates, Validator
{
    /** @param list<DateTimeImmutable> $dates */
    public function __construct(private array $dates)
    {
    }

    public function value(): string
    {
        return 'S-1';
    }

    public function compact(): string
    {
        return 'S1';
    }

    public function encodedBirthDate(): ?DateTimeImmutable
    {
        return count($this->dates) === 1 ? $this->dates[0] : null;
    }

    public function birthDateCandidates(): array
    {
        return $this->dates;
    }
}

it('compares the personal fields of an application class', function (): void {
    $at = new DateTimeImmutable('2026-03-01 UTC');
    $birthDate = new DateTimeImmutable('2006-03-02 UTC');
    $member = new ApplicationMemberNumber($birthDate, EncodedSex::Female);

    expect(CivilAge::years($member, $at))->toBe(19)
        ->and((new PersonalRequirements($at, 19, 19, $birthDate, EncodedSex::Female))->failure($member))->toBeNull()
        ->and((new PersonalRequirements($at, minAge: 20))->failure($member))->toBe(RequirementFailure::Mismatch)
        ->and((new PersonalRequirements($at, sex: EncodedSex::Male))->failure($member))->toBe(RequirementFailure::Mismatch)
        ->and((new PersonalRequirements($at, minAge: 19))->failure(new ApplicationMemberNumber(null, null)))->toBe(RequirementFailure::Unavailable);
});

it('requires every possible birth date of an application class to agree', function (): void {
    $at = new DateTimeImmutable('2026-03-01 UTC');
    $adult = new PersonalRequirements($at, minAge: 18);
    $dates = static fn (string ...$days): ApplicationShortYearNumber => new ApplicationShortYearNumber(array_map(static fn (string $day): DateTimeImmutable => new DateTimeImmutable($day.' UTC'), $days));

    expect($adult->failure($dates('1885-01-01', '1985-01-01')))->toBeNull()
        ->and($adult->failure($dates('1915-01-01', '2015-01-01')))->toBe(RequirementFailure::Unavailable)
        ->and((new PersonalRequirements($at, maxAge: 5))->failure($dates('1915-01-01', '2015-01-01')))->toBe(RequirementFailure::Mismatch)
        ->and($adult->failure($dates()))->toBe(RequirementFailure::Unavailable)
        ->and(CivilAge::years($dates('1915-01-01', '2015-01-01'), $at))->toBeNull();
});
