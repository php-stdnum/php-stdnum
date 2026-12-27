<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Integration\IdentifierCodec;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\Semantic\CivilAge;
use Stdnum\Semantic\EncodedSex;
use Stdnum\Semantic\PersonalRequirements;
use Stdnum\Semantic\RequirementFailure;

/*
 * A CNP that starts with 7 or 8 does not state the century of the birth date. The
 * numbers are synthetic. Their control digits were computed outside the library.
 */

$at = new DateTimeImmutable('2026-06-15 UTC');
$adult = new PersonalRequirements($at, minAge: 18);
$minor = new PersonalRequirements($at, maxAge: 17);
$dates = static fn (Cnp $cnp): array => array_map(static fn (DateTimeImmutable $date): string => $date->format('Y-m-d'), $cnp->birthDateCandidates());

it('needs one answer for every supported birth date', function (string $value, array $readings, ?RequirementFailure $isAdult, ?RequirementFailure $isMinor) use ($at, $adult, $minor, $dates): void {
    $cnp = new Cnp($value, $at);
    expect($dates($cnp))->toBe($readings)
        ->and($adult->failure($cnp))->toBe($isAdult)
        ->and($minor->failure($cnp))->toBe($isMinor);
})->with([
    'one eligible century' => ['7850611121014', ['1985-06-11'], null, RequirementFailure::Mismatch],
    'both readings are adults' => ['7050611121013', ['2005-06-11', '1905-06-11'], null, RequirementFailure::Mismatch],
    'a child or an adult' => ['7150611121011', ['2015-06-11', '1915-06-11'], RequirementFailure::Unavailable, RequirementFailure::Unavailable],
    'the same for a woman' => ['8150611121011', ['2015-06-11', '1915-06-11'], RequirementFailure::Unavailable, RequirementFailure::Unavailable],
    'a baby or a centenarian' => ['7250611121016', ['2025-06-11', '1925-06-11'], RequirementFailure::Unavailable, RequirementFailure::Unavailable],
    'eighteen today' => ['7080615121019', ['2008-06-15', '1908-06-15'], null, RequirementFailure::Mismatch],
    'eighteen tomorrow' => ['7080616121011', ['2008-06-16', '1908-06-16'], RequirementFailure::Unavailable, RequirementFailure::Unavailable],
    'born today' => ['7260615121015', ['2026-06-15', '1926-06-15'], RequirementFailure::Unavailable, RequirementFailure::Unavailable],
    'the recent reading is still in the future' => ['7260616121018', ['1926-06-16'], null, RequirementFailure::Mismatch],
    '29 February exists only in 2000' => ['7000229121015', ['2000-02-29'], null, RequirementFailure::Mismatch],
    '29 February exists in both centuries' => ['7040229121018', ['2004-02-29', '1904-02-29'], null, RequirementFailure::Mismatch],
    'county 48 ends in 1979' => ['7150611481017', ['1915-06-11'], null, RequirementFailure::Mismatch],
    'county 47 has no such limit' => ['7150611471011', ['2015-06-11', '1915-06-11'], RequirementFailure::Unavailable, RequirementFailure::Unavailable],
    'a stated birth in 2015' => ['5150611121016', ['2015-06-11'], RequirementFailure::Mismatch, null],
    'a stated birth in 1915' => ['1150611121019', ['1915-06-11'], null, RequirementFailure::Mismatch],
    'a stated birth in 1885' => ['3850611121017', ['1885-06-11'], null, RequirementFailure::Mismatch],
    'a stated birthday tomorrow' => ['6080616121011', ['2008-06-16'], RequirementFailure::Mismatch, null],
]);

it('compares a 29 February birthday on 1 March in a common year', function (): void {
    $cnp = new Cnp('7040229121018', new DateTimeImmutable('2022-02-28 UTC'));
    foreach (['2022-02-28' => RequirementFailure::Unavailable, '2022-03-01' => null] as $day => $expected) {
        expect((new PersonalRequirements(new DateTimeImmutable($day), minAge: 18))->failure($cnp))->toBe($expected);
    }
});

it('compares an exact birth date with every supported reading', function () use ($at): void {
    $cnp = new Cnp('7150611121011', $at);
    $only = new Cnp('7850611121014', $at);
    $day = static fn (string $date, ?int $minAge = null): ?RequirementFailure => (new PersonalRequirements($at, $minAge, birthDate: new DateTimeImmutable($date)))->failure($cnp);
    expect($day('2015-06-11'))->toBe(RequirementFailure::Unavailable)
        ->and($day('1915-06-11'))->toBe(RequirementFailure::Unavailable)
        ->and($day('1915-06-11', 18))->toBe(RequirementFailure::Unavailable)
        // Neither reading is this day, so the number contradicts it.
        ->and($day('2015-06-12'))->toBe(RequirementFailure::Mismatch)
        // Only one century is supported here. The comparison is as complete as the readings.
        ->and((new PersonalRequirements($at, birthDate: new DateTimeImmutable('1985-06-11')))->failure($only))->toBeNull();
});

it('keeps a certain mismatch of the sex ahead of an unknown age', function () use ($at): void {
    $cnp = new Cnp('7150611121011', $at);
    expect((new PersonalRequirements($at, minAge: 18, sex: EncodedSex::Female))->failure($cnp))->toBe(RequirementFailure::Mismatch)
        ->and((new PersonalRequirements($at, minAge: 18, sex: EncodedSex::Male))->failure($cnp))->toBe(RequirementFailure::Unavailable);
});

it('leaves an inferred date out of the encoded date and the exact age', function () use ($at): void {
    foreach (['7850611121014', '7150611121011'] as $value) {
        foreach ([$cnp = new Cnp($value, $at), unserialize(serialize($cnp))] as $copy) {
            expect($copy->encodedBirthDate())->toBeNull()
                ->and(CivilAge::years($copy, $at))->toBeNull()
                ->and($copy->centuryIsInferred)->toBeTrue()
                ->and($copy->birthDateCandidates())->toEqual($copy->getBirthDateCandidates());
        }
    }
});

it('judges an object again on the current day', function (): void {
    // The object was parsed in 2020, when 2023 was in the future.
    $cnp = new Cnp('7230611121011', new DateTimeImmutable('2020-01-01 UTC'));
    expect($cnp->getBirthDate()->format('Y'))->toBe('1923')->and(count($cnp->birthDateCandidates()))->toBe(1);
    $today = new DateTimeImmutable('2026-06-15');
    expect((new IdentifierCodec('ro.cnp', now: $today, requirements: new PersonalRequirements($today, minAge: 18)))->failureCode($cnp))->toBe('requirement_unavailable')
        // A direct comparison reads the object as it was parsed.
        ->and((new PersonalRequirements($today, minAge: 18))->failure($cnp))->toBeNull();
});
