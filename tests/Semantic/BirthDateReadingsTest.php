<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BE\Rrn;
use Stdnum\Contract\EncodesBirthDate;
use Stdnum\Contract\InfersBirthDate;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Registry\Registry;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\Semantic\CivilAge;
use Stdnum\Semantic\EncodedSex;
use Stdnum\Semantic\PersonalRequirements;
use Stdnum\Semantic\RequirementFailure;
use Stdnum\Tests\Integration\Fixtures\IdentifierSamples;

/*
 * A CNP that starts with 7 or 8 does not state the century of the birth date. The
 * numbers are synthetic. Their control digits were computed outside the library.
 */

$at = new DateTimeImmutable('2026-06-15 UTC');
$adult = static fn (bool $inferred = false): PersonalRequirements => new PersonalRequirements($at, minAge: 18, allowInferredBirthDate: $inferred);
$minor = static fn (bool $inferred = false): PersonalRequirements => new PersonalRequirements($at, maxAge: 17, allowInferredBirthDate: $inferred);
$dates = static fn (Cnp $cnp): array => array_map(static fn (DateTimeImmutable $date): string => $date->format('Y-m-d'), $cnp->birthDateCandidates());

it('needs one answer for every supported birth date', function (string $value, array $readings, ?RequirementFailure $isAdult, ?RequirementFailure $isMinor) use ($at, $adult, $minor, $dates): void {
    $cnp = new Cnp($value, $at);
    expect($dates($cnp))->toBe($readings)
        ->and($adult()->failure($cnp))->toBe($isAdult)
        ->and($minor()->failure($cnp))->toBe($isMinor)
        // The option repeats the reading of getBirthDate(). It always knows an age.
        ->and($adult(true)->failure($cnp))->toBe($cnp->getAgeInYears($at) >= 18 ? null : RequirementFailure::Mismatch)
        ->and($minor(true)->failure($cnp))->toBe($cnp->getAgeInYears($at) < 18 ? null : RequirementFailure::Mismatch)
        ->and($cnp->inferredBirthDate())->toEqual($cnp->getBirthDate());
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
    $cnp = new Cnp('7080229121010', new DateTimeImmutable('2026-06-15 UTC'));
    foreach (['2026-02-28' => RequirementFailure::Mismatch, '2026-03-01' => null] as $day => $expected) {
        $rule = new PersonalRequirements(new DateTimeImmutable($day), minAge: 18, allowInferredBirthDate: true);
        expect($rule->failure($cnp))->toBe($expected);
    }
});

it('never confirms an exact birth date with an inferred century', function () use ($at): void {
    $cnp = new Cnp('7150611121011', $at);
    $only = new Cnp('7850611121014', $at);
    foreach ([false, true] as $inferred) {
        $day = static fn (string $date, ?int $minAge = null): ?RequirementFailure => (new PersonalRequirements($at, $minAge, birthDate: new DateTimeImmutable($date), allowInferredBirthDate: $inferred))->failure($cnp);
        expect($day('2015-06-11'))->toBe(RequirementFailure::Unavailable)
            ->and($day('1915-06-11'))->toBe(RequirementFailure::Unavailable)
            ->and($day('1915-06-11', 18))->toBe(RequirementFailure::Unavailable)
            // Neither reading is this day, so the number contradicts it.
            ->and($day('2015-06-12'))->toBe(RequirementFailure::Mismatch)
            // Only one century is supported here. The comparison is as complete as the readings.
            ->and((new PersonalRequirements($at, birthDate: new DateTimeImmutable('1985-06-11'), allowInferredBirthDate: $inferred))->failure($only))->toBeNull();
    }
});

it('keeps a certain mismatch of the sex ahead of an unknown age', function () use ($at): void {
    $cnp = new Cnp('7150611121011', $at);
    foreach ([false, true] as $inferred) {
        expect((new PersonalRequirements($at, minAge: 18, sex: EncodedSex::Female, allowInferredBirthDate: $inferred))->failure($cnp))->toBe(RequirementFailure::Mismatch);
    }
    expect((new PersonalRequirements($at, minAge: 18, sex: EncodedSex::Male))->failure($cnp))->toBe(RequirementFailure::Unavailable)
        ->and((new PersonalRequirements($at, minAge: 10, maxAge: 12, sex: EncodedSex::Male, allowInferredBirthDate: true))->failure($cnp))->toBeNull();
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

it('uses all candidates when an application has no matching preferred date', function () use ($at): void {
    $earlier = new DateTimeImmutable('1915-06-11 UTC');
    $later = new DateTimeImmutable('2015-06-11 UTC');
    $number = static fn (array $dates, ?DateTimeImmutable $preferred = null) => new class ($dates, $preferred) implements InfersBirthDate, \Stdnum\Contract\Validator {
        public function __construct(private array $dates, private ?DateTimeImmutable $preferred)
        {
        }

        public function value(): string
        {
            return 'member';
        }

        public function compact(): string
        {
            return $this->value();
        }

        public function encodedBirthDate(): ?DateTimeImmutable
        {
            return count($this->dates) === 1 ? $this->dates[0] : null;
        }

        public function birthDateCandidates(): array
        {
            return $this->dates;
        }

        public function inferredBirthDate(): ?DateTimeImmutable
        {
            return $this->preferred;
        }
    };
    $policy = new PersonalRequirements($at, minAge: 18, allowInferredBirthDate: true);
    expect($policy->failure($number([$earlier])))->toBeNull()
        ->and($policy->failure($number([$later])))->toBe(RequirementFailure::Mismatch)
        ->and($policy->failure($number([$later], $earlier)))->toBe(RequirementFailure::Mismatch)
        ->and($policy->failure($number([], $earlier)))->toBe(RequirementFailure::Unavailable)
        ->and($policy->failure($number([$later, $earlier])))->toBe(RequirementFailure::Unavailable)
        ->and($policy->failure($number([$later, $earlier], clone $earlier)))->toBeNull();
});

it('changes nothing for a type that infers no birth date', function (): void {
    $infers = [];
    foreach (Registry::all() as ['id' => $id, 'class' => $class]) {
        if (! is_a($class, EncodesBirthDate::class, true)) {
            continue;
        }
        if (is_a($class, InfersBirthDate::class, true)) {
            $infers[] = $id;

            continue;
        }
        $now = IdentifierSamples::now();
        $identifier = (new IdentifierCodec($id, now: $now))->parse(IdentifierSamples::all()[$class]['valid']);
        foreach ([[18, null], [null, 17], [0, 200], [60, 90]] as [$min, $max]) {
            expect((new PersonalRequirements($now, $min, $max, allowInferredBirthDate: true))->failure($identifier))
                ->toBe((new PersonalRequirements($now, $min, $max))->failure($identifier), $id);
        }
    }
    expect($infers)->toBe(['ro.cnp']);

    // This Belgian number fits 1912 and 1812. The option does not choose between them.
    $rrn = Rrn::parse(IdentifierSamples::all()[Rrn::class]['valid']);
    foreach ([false, true] as $inferred) {
        $between = new PersonalRequirements(new DateTimeImmutable('2026-06-15'), maxAge: CivilAge::fromDate($rrn->birthDateCandidates()[0], new DateTimeImmutable('2026-06-15')), allowInferredBirthDate: $inferred);
        expect($between->failure($rrn))->toBe(count($rrn->birthDateCandidates()) > 1 ? RequirementFailure::Unavailable : null);
    }
});

it('uses the day of each validation when a rule has no day of its own', function (): void {
    $rule = new PersonalRequirements(minAge: 18);
    $value = '6080616121011';
    $day = static fn (string $date): ?string => (new IdentifierCodec('ro.cnp', now: new DateTimeImmutable($date), requirements: $rule))->failureCode($value);
    expect($day('2026-06-15'))->toBe('requirement_mismatch')
        ->and($day('2026-06-16'))->toBeNull()
        // A rule with its own day keeps it.
        ->and((new IdentifierCodec('ro.cnp', now: new DateTimeImmutable('2030-01-01'), requirements: new PersonalRequirements(new DateTimeImmutable('2026-06-15'), minAge: 18)))->failureCode($value))->toBe('requirement_mismatch')
        ->and($rule->failure(new Cnp($value), new DateTimeImmutable('2026-06-15')))->toBe(RequirementFailure::Mismatch)
        ->and($rule->failure(new Cnp($value), new DateTimeImmutable('2026-06-16')))->toBeNull();

    // Without any configured day, the rule compares with today.
    $age = CivilAge::years(new Cnp('1850611121013'), new DateTimeImmutable('now', new DateTimeZone('UTC')));
    expect((new IdentifierCodec('ro.cnp', requirements: new PersonalRequirements(minAge: $age, maxAge: $age)))->failureCode('1850611121013'))->toBeNull()
        ->and((new IdentifierCodec('ro.cnp', requirements: new PersonalRequirements(minAge: $age + 1)))->failureCode('1850611121013'))->toBe('requirement_mismatch')
        ->and((new PersonalRequirements(minAge: $age, maxAge: $age))->failure(new Cnp('1850611121013')))->toBeNull()
        ->and(abs((new PersonalRequirements(minAge: 18))->reference()->getTimestamp() - time()))->toBeLessThan(60);
});

it('judges an object again on the current day', function (): void {
    // The object was parsed in 2020, when 2023 was in the future.
    $cnp = new Cnp('7230611121011', new DateTimeImmutable('2020-01-01 UTC'));
    expect($cnp->getBirthDate()->format('Y'))->toBe('1923')->and(count($cnp->birthDateCandidates()))->toBe(1);
    $code = static fn (bool $inferred): ?string => (new IdentifierCodec('ro.cnp', now: new DateTimeImmutable('2026-06-15'), requirements: new PersonalRequirements(minAge: 18, allowInferredBirthDate: $inferred)))->failureCode($cnp);
    expect($code(false))->toBe('requirement_unavailable')
        ->and($code(true))->toBe('requirement_mismatch')
        // A direct comparison reads the object as it was parsed.
        ->and((new PersonalRequirements(new DateTimeImmutable('2026-06-15'), minAge: 18))->failure($cnp))->toBeNull();
});

it('restores a rule that an earlier release serialized as the strict default', function () use ($at): void {
    // The five fields of v0.5.1, without the choice of a mode.
    $name = PersonalRequirements::class;
    $fields = [];
    foreach (['at' => $at, 'minAge' => 18, 'maxAge' => null, 'birthDate' => null, 'sex' => null] as $field => $value) {
        $fields["\0{$name}\0{$field}"] = $value;
    }
    $earlier = unserialize('O:'.strlen($name).':"'.$name.'":'.substr(serialize($fields), 2));
    expect($earlier->failure(new Cnp('7150611121011', $at)))->toBe(RequirementFailure::Unavailable)
        ->and($earlier->failure(new Cnp('7850611121014', $at)))->toBeNull()
        ->and($earlier->reference())->toEqual($at);

    $rule = new PersonalRequirements($at, minAge: 18, allowInferredBirthDate: true);
    expect(unserialize(serialize($rule))->failure(new Cnp('7150611121011', $at)))->toBe(RequirementFailure::Mismatch)
        ->and(json_encode($rule))->toBe('{}')
        ->and(print_r($rule, true))->toBe("{$name} Object\n(\n)\n");
});
