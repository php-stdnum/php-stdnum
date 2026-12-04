<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\RO\Cnp\Cnp;
use Stdnum\RO\Cnp\Enum\CnpFormat;
use Stdnum\RO\Cnp\Enum\CountyKind;
use Stdnum\RO\Cnp\Enum\Gender;
use Stdnum\RO\Cnp\Enum\InvalidCnpReason;
use Stdnum\RO\Cnp\Exception\InvalidCnpException;
use Stdnum\Tests\RO\Cnp\TestVectors;

it('parses every documented valid CNP', function (string $cnp): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $parsed = Cnp::parse($cnp, now: $now);
    expect($parsed->value)->toBe($cnp);
})->with(array_values(TestVectors::VALID_CNPS));

it('exposes derived properties for S=1 M 1985 Alba', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $cnp = Cnp::parse('1850314011238', now: $now);
    expect($cnp->gender)->toBe(Gender::Male);
    expect($cnp->birthDate->format('Y-m-d'))->toBe('1985-03-14');
    expect($cnp->county->code)->toBe('01');
    expect($cnp->county->name)->toBe('Alba');
    expect($cnp->sequenceNumber)->toBe(123);
    expect($cnp->checkDigit)->toBe(8);
    expect($cnp->century)->toBe(20);
    expect($cnp->isForeignResident)->toBeFalse();
    expect($cnp->isHistorical)->toBeFalse();
});

it('flags isHistorical for S=3,4', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    expect(Cnp::parse('3500620127897', now: $now)->isHistorical())->toBeTrue();
    expect(Cnp::parse('4750903393211', now: $now)->isHistorical())->toBeTrue();
});

it('flags isForeignResident for S=7,8', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    expect(Cnp::parse('7850418122001', now: $now)->isForeignResident())->toBeTrue();
    expect(Cnp::parse('8100822123001', now: $now)->isForeignResident())->toBeTrue();
});

it('flags isUnifiedCounty for JJ=70', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $cnp = Cnp::parse('5250115708889', now: $now);
    expect($cnp->isUnifiedCounty())->toBeTrue();
    expect($cnp->county->kind)->toBe(CountyKind::Unified);
});

it('rejects a leading 9 — that is the NIF, a different identifier', function (): void {
    // An ANAF NIF and other strings starting with 9 are outside the CNP field.
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));

    foreach ([TestVectors::NIF_SPECIMEN, '9850314121234'] as $value) {
        try {
            Cnp::parse($value, now: $now);
            $this->fail("Expected InvalidCnpException for {$value}.");
        } catch (InvalidCnpException $e) {
            expect($e->reason)->toBe(InvalidCnpReason::InvalidGender);
        }
    }
});

it('accepts the district codes the jurisdiction lists but does not explain', function (string $value): void {
    // The Romania TIN sheet names the CNP and states the field "can only take the
    // values 01 to 47, 51 and 52, 70 or 80 to 83". Codes 80–83 have no county name.
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $cnp = Cnp::parse($value, now: $now);

    expect($cnp->county->kind)->toBe(CountyKind::Unresolved)
        ->and($cnp->county->isoCode)->toBeNull();
})->with(TestVectors::UNRESOLVED_DISTRICT);

it('throws InvalidFormat for malformed inputs', function (string $value, string $why): void {
    try {
        \Stdnum\RO\Cnp\Cnp::parse($value);
        test()->fail("Expected InvalidCnpException for '{$value}' ({$why}).");
    } catch (InvalidCnpException $e) {
        expect($e->reason)->toBe(InvalidCnpReason::InvalidFormat);
    }
})->with(TestVectors::INVALID_CNPS['invalid_format']);

it('throws InvalidGender for forbidden S values', function (string $value, string $why): void {
    try {
        \Stdnum\RO\Cnp\Cnp::parse($value);
        test()->fail("Expected InvalidGender for '{$value}' ({$why}).");
    } catch (InvalidCnpException $e) {
        expect($e->reason)->toBe(InvalidCnpReason::InvalidGender);
    }
})->with(TestVectors::INVALID_CNPS['invalid_gender']);

it('throws InvalidDate for impossible YYMMDD combinations', function (string $value, string $why): void {
    try {
        \Stdnum\RO\Cnp\Cnp::parse($value);
        test()->fail("Expected InvalidDate for '{$value}' ({$why}).");
    } catch (InvalidCnpException $e) {
        expect($e->reason)->toBe(InvalidCnpReason::InvalidDate);
    }
})->with(TestVectors::INVALID_CNPS['invalid_date']);

it('throws InvalidCounty for unallocated JJ codes', function (string $value, string $why): void {
    try {
        \Stdnum\RO\Cnp\Cnp::parse($value);
        test()->fail("Expected InvalidCounty for '{$value}' ({$why}).");
    } catch (InvalidCnpException $e) {
        expect($e->reason)->toBe(InvalidCnpReason::InvalidCounty);
    }
})->with(TestVectors::INVALID_CNPS['invalid_county']);

it('throws DefunctCounty for JJ=48 outside its legacy date range', function (string $value, string $why): void {
    try {
        \Stdnum\RO\Cnp\Cnp::parse($value);
        test()->fail("Expected DefunctCounty for '{$value}' ({$why}).");
    } catch (InvalidCnpException $e) {
        expect($e->reason)->toBe(InvalidCnpReason::DefunctCounty);
    }
})->with(TestVectors::INVALID_CNPS['defunct_county']);

it('accepts a fixed-century 1990 birth with listed county 47', function (): void {
    // Synthetic 1990-05-15, JJ=47, ordinal 123. The weighted sum is 225 (mod 11 = 5).
    $value = '1900515471235';
    $now = new DateTimeImmutable('2026-12-04 UTC');

    expect(Cnp::isValidFormat($value))->toBeTrue()
        ->and(Cnp::isValidDate($value, $now))->toBeTrue()
        ->and(Cnp::isValidCounty($value))->toBeTrue()
        ->and(Cnp::isValidChecksum($value))->toBeTrue()
        ->and(Cnp::check($value, $now))->toBeNull()
        ->and(Cnp::isValid($value, $now))->toBeTrue()
        ->and(Cnp::tryParse($value, $now)?->compact())->toBe($value);
    $cnp = Cnp::parse($value, $now);
    expect($cnp->centuryIsInferred)->toBeFalse()
        ->and($cnp->toArray($now)['birthDateCandidates'])->toBe(['1990-05-15']);
});

it('reports the first failing guard for county 47 or 48', function (string $value, InvalidCnpReason $reason): void {
    $now = new DateTimeImmutable('2026-12-04 UTC');
    expect(Cnp::check($value, $now))->toBe($reason)
        ->and(Cnp::tryParse($value, $now))->toBeNull();
})->with([
    '47 zero sequence, valid checksum' => ['1900515470006', InvalidCnpReason::InvalidSequence],
    '47 zero sequence, bad checksum' => ['1900515470007', InvalidCnpReason::InvalidSequence],
    '47 nonzero sequence, bad checksum' => ['1900515471236', InvalidCnpReason::InvalidChecksum],
    '48 date boundary before sequence' => ['1900515480003', InvalidCnpReason::DefunctCounty],
    '47 invalid leap date in both centuries' => ['7010229471232', InvalidCnpReason::InvalidDate],
    '48 valid leap date only after the boundary' => ['7000229480010', InvalidCnpReason::DefunctCounty],
    '48 earlier date equals the boundary' => ['7790804480016', InvalidCnpReason::DefunctCounty],
    '48 earlier date exceeds the boundary' => ['7850315480011', InvalidCnpReason::DefunctCounty],
]);

it('returns every eligible foreign-resident birth date in preference order', function (string $value, array $dates): void {
    $now = new DateTimeImmutable('2026-12-04 UTC');
    $cnp = Cnp::parse($value, now: $now);

    expect($cnp->getBirthDate()->format('Y-m-d'))->toBe($dates[0])
        ->and(array_map(static fn (DateTimeImmutable $day): string => $day->format('Y-m-d'), $cnp->getBirthDateCandidates()))->toBe($dates)
        ->and($cnp->centuryIsInferred)->toBeTrue()
        ->and($cnp->getGender())->toBe($value[0] === '7' ? Gender::Male : Gender::Female)
        ->and($cnp->isForeignResident())->toBeTrue()
        ->and($cnp->isHistorical())->toBeFalse();
})->with([
    '47, S=7, two readings' => ['7080615471238', ['2008-06-15', '1908-06-15']],
    '47, S=8, two readings' => ['8080615471231', ['2008-06-15', '1908-06-15']],
    '47, later reading in the future' => ['7850315470012', ['1985-03-15']],
    '47, leap day in 2000 only' => ['7000229470013', ['2000-02-29']],
    '48, S=7, earlier-century fallback' => ['7080615481235', ['1908-06-15']],
    '48, S=8, earlier-century fallback' => ['8080615481237', ['1908-06-15']],
    '48, last eligible earlier date' => ['7790803480013', ['1979-08-03']],
    'ordinary county, two readings' => ['7200315400012', ['2020-03-15', '1920-03-15']],
]);

it('rejects future birth dates in county 47', function (): void {
    $before = new DateTimeImmutable('1908-06-14 UTC');
    expect(Cnp::check('7080615471238', $before))->toBe(InvalidCnpReason::InvalidDate)
        ->and(Cnp::check('5080615471234', $before))->toBe(InvalidCnpReason::InvalidDate);
});

it('reconstructs county 47 projections from the digits and the saved reference', function (): void {
    $value = '7080615471238';
    $now = new DateTimeImmutable('2026-12-04 UTC');
    $cnp = Cnp::parse($value, now: $now);
    // Pre-hook payloads contained a private reference and the old derived properties.
    $properties = (array) $cnp;
    $properties['birthDate'] = new DateTimeImmutable('1908-06-15 UTC');
    $properties['century'] = 20;
    $class = Cnp::class;
    $legacy = 'O:'.strlen($class).':"'.$class.'":'.substr(serialize($properties), 2);

    expect($cnp->__serialize())->toBe(['value' => $value, 'reference' => $now]);
    foreach ([$cnp, unserialize(serialize($cnp)), unserialize($legacy)] as $copy) {
        expect((string) $copy)->toBe($value)
            ->and(json_encode($copy))->toBe('"'.$value.'"')
            ->and($copy->getCentury())->toBe(21)
            ->and($copy->getBirthDate()->format('Y-m-d'))->toBe('2008-06-15')
            ->and($copy->getAgeInYears($now))->toBe(18)
            ->and($copy->canVote(new DateTimeImmutable('2026-06-14 UTC')))->toBeFalse()
            ->and($copy->toObject($now)->birthDateCandidates)->toBe(['2008-06-15', '1908-06-15']);
    }
});

it('throws InvalidSequence for the forbidden NNN=000', function (string $value, string $why): void {
    try {
        \Stdnum\RO\Cnp\Cnp::parse($value);
        test()->fail("Expected InvalidSequence for '{$value}' ({$why}).");
    } catch (InvalidCnpException $e) {
        expect($e->reason)->toBe(InvalidCnpReason::InvalidSequence);
    }
})->with(TestVectors::INVALID_CNPS['invalid_sequence']);

it('throws InvalidChecksum when the last digit does not match', function (string $value, string $why): void {
    try {
        \Stdnum\RO\Cnp\Cnp::parse($value);
        test()->fail("Expected InvalidChecksum for '{$value}' ({$why}).");
    } catch (InvalidCnpException $e) {
        expect($e->reason)->toBe(InvalidCnpReason::InvalidChecksum);
    }
})->with(TestVectors::INVALID_CNPS['invalid_checksum']);

it('tryParse returns null for any invalid CNP', function (): void {
    expect(Cnp::tryParse(''))->toBeNull();
    expect(Cnp::tryParse('1850314011233'))->toBeNull();
});

it('isValid covers all static facets', function (): void {
    expect(Cnp::isValid('1850314011238'))->toBeTrue();
    expect(Cnp::isValid('1850314011233'))->toBeFalse();
    expect(Cnp::isValidFormat('1850314011238'))->toBeTrue();
    expect(Cnp::isValidFormat('not-numeric'))->toBeFalse();
    expect(Cnp::isValidChecksum('1850314011238'))->toBeTrue();
    expect(Cnp::isValidChecksum('1850314011233'))->toBeFalse();
    expect(Cnp::isValidCounty('1850314011238'))->toBeTrue();
    expect(Cnp::isValidCounty('1850314491234'))->toBeFalse();
    // JJ is 00; the adjacent 01 spans the county and sequence fields.
    expect(Cnp::isValidCounty('1850314001000'))->toBeFalse();
});

it('formats raw, masked and separated', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $cnp = Cnp::parse('1850314011238', now: $now);
    expect($cnp->format(CnpFormat::Raw))->toBe('1850314011238');
    expect($cnp->format(CnpFormat::Masked))->toBe('1*********238');
    expect($cnp->format(CnpFormat::Separated))->toBe('1 85 03 14 01 123 8');
    expect($cnp->mask())->toBe('1*********238');
});

it('strips whitespace so a CNP re-ingests its own format(Separated) output', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $cnp = Cnp::parse('1850314011238', now: $now);

    // The Separated presentation and stray pasted whitespace both round-trip to
    // the canonical 13-digit value; a dot (not whitespace) is still InvalidFormat.
    expect(Cnp::parse($cnp->format(CnpFormat::Separated), now: $now)->value())->toBe('1850314011238')
        ->and(Cnp::parse(" 1850314011238\n", now: $now)->value())->toBe('1850314011238')
        ->and(Cnp::check('1850314.011238', now: $now))->toBe(InvalidCnpReason::InvalidFormat);
});

it('serialises to JSON as the raw string only (PII safety)', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $cnp = Cnp::parse('1850314011238', now: $now);
    expect(json_encode($cnp))->toBe('"1850314011238"');
    expect((string) $cnp)->toBe('1850314011238');
});

it('toArray expands the full set of derived attributes', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $arr = Cnp::parse('1850314011238', now: $now)->toArray($now);
    $expected = [
        'value' => '1850314011238',
        'gender' => 'M',
        'birthDate' => '1985-03-14',
        'centuryIsInferred' => false,
        'birthDateCandidates' => ['1985-03-14'],
        'age' => 41,
        'century' => 20,
        'sequenceNumber' => 123,
        'checkDigit' => 8,
        'isForeignResident' => false,
        'isHistorical' => false,
        'county' => ['code' => '01', 'name' => 'Alba', 'nameAscii' => 'Alba', 'isoCode' => 'AB', 'kind' => 'county'],
    ];
    foreach ($expected as $key => $value) {
        expect($arr)->toHaveKey($key)->and($arr[$key])->toBe($value);
    }
});

it('age boundary: exactly 18 on the reference date → isAdult true', function (): void {
    $at = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $cnp = Cnp::parse(TestVectors::AGE_BOUNDARY_CNPS['18_exact'], now: $at);
    expect($cnp->isAdult(at: $at))->toBeTrue();
    expect($cnp->isMinor(at: $at))->toBeFalse();
    expect($cnp->canVote(at: $at))->toBeTrue();
});

it('age boundary: 1 day short of 18 → isAdult false', function (): void {
    $at = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $cnp = Cnp::parse(TestVectors::AGE_BOUNDARY_CNPS['just_under_18'], now: $at);
    expect($cnp->isAdult(at: $at))->toBeFalse();
    expect($cnp->isMinor(at: $at))->toBeTrue();
    expect($cnp->canVote(at: $at))->toBeFalse();
});

it('hasIdentityCard at exactly 14 → true', function (): void {
    $at = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $cnp = Cnp::parse(TestVectors::AGE_BOUNDARY_CNPS['14_exact'], now: $at);
    expect($cnp->hasIdentityCard(at: $at))->toBeTrue();
});

it('hasIdentityCard 1 day short of 14 → false', function (): void {
    $at = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $cnp = Cnp::parse(TestVectors::AGE_BOUNDARY_CNPS['just_under_14'], now: $at);
    expect($cnp->hasIdentityCard(at: $at))->toBeFalse();
});

it('isAdult accepts a configurable threshold', function (): void {
    $at = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $cnp = Cnp::parse(TestVectors::AGE_BOUNDARY_CNPS['14_exact'], now: $at);
    expect($cnp->isAdult(threshold: 14, at: $at))->toBeTrue();
    expect($cnp->isAdult(threshold: 18, at: $at))->toBeFalse();
});

it('uses the local civil birthday for age, eligibility and projections', function (): void {
    // Synthetic 2008-12-04, county 40, sequence 123.
    $cnp = Cnp::parse('5081204401231', now: new DateTimeImmutable('2010-01-01 UTC'));
    $restored = unserialize(serialize($cnp), ['allowed_classes' => [Cnp::class, DateTimeImmutable::class]]);
    $east = new DateTimeZone('Europe/Bucharest');
    $early = new class ('2026-12-04 00:30', $east) extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('A presentation override cannot supply the civil date.');
        }
    };
    $west = new DateTimeImmutable('2026-12-03 23:30 America/New_York');

    foreach ([
        [$early, 18, 0, 0],
        [new DateTimeImmutable('2026-12-04 23:59', $east), 18, 0, 0],
        [$west, 17, 11, 29],
        [$west->setTimezone($east), 18, 0, 0], // Same instant as the previous row.
    ] as [$at, $years, $months, $days]) {
        $duration = ['years' => $years, 'months' => $months, 'days' => $days];
        expect($cnp->getAge($at)->toArray())->toBe($duration)
            ->and($cnp->getAgeAt($at)->toArray())->toBe($duration)
            ->and($cnp->getAgeInYears($at))->toBe($years)
            ->and($cnp->isAdult(at: $at))->toBe($years >= 18)
            ->and($cnp->canVote($at))->toBe($years >= 18)
            ->and($cnp->isMinor($at))->toBe($years < 18)
            ->and($cnp->toArray($at)['age'])->toBe($years)
            ->and($cnp->toObject($at)->age)->toBe($years)
            ->and($restored->getAgeAt($at)->toArray())->toBe($duration);
    }

    expect($cnp->hasIdentityCard(new DateTimeImmutable('2022-12-03 23:30 America/New_York')))->toBeFalse()
        ->and($cnp->hasIdentityCard(new DateTimeImmutable('2022-12-04 00:30', $east)))->toBeTrue();
});

it('distinguishes the local birth day from the previous day at zero age', function (): void {
    $cnp = Cnp::parse('5081204401231', now: new DateTimeImmutable('2010-01-01 UTC'));
    $before = new DateTimeImmutable('2008-12-03 23:30 America/New_York');
    $birth = new DateTimeImmutable('2008-12-04 00:30 Europe/Bucharest');

    foreach ([$before, $birth] as $at) {
        expect($cnp->getAge($at)->toArray())->toBe(['years' => 0, 'months' => 0, 'days' => 0])
            ->and($cnp->isAdult(threshold: 0, at: $at))->toBeTrue()
            ->and($cnp->isAdult(threshold: -1, at: $at))->toBeTrue()
            ->and($cnp->isAdult(threshold: 1, at: $at))->toBeFalse();
    }
    expect($cnp->isMinor($before))->toBeFalse()
        ->and($cnp->isMinor($birth))->toBeTrue();
});

it('preserves all calendar duration components', function (string $value, string $at, int $years, int $months, int $days): void {
    $cnp = Cnp::parse($value, now: new DateTimeImmutable('2010-01-01 UTC'));
    expect($cnp->getAgeAt(new DateTimeImmutable($at))->toArray())
        ->toBe(['years' => $years, 'months' => $months, 'days' => $days]);
})->with([
    // Synthetic 2008 births, county 40, sequence 123.
    'leap birthday on February 28 in a common year' => ['5080229401235', '2026-02-28 23:30 America/New_York', 17, 11, 30],
    'leap birthday on March 1 in a common year' => ['5080229401235', '2026-03-01 00:30 Europe/Bucharest', 18, 0, 0],
    'January 31 to March 1' => ['5080131401235', '2026-03-01 00:30 Europe/Bucharest', 18, 0, 29],
    'summer birthday in Kathmandu' => ['5080615401233', '2026-06-15 00:30 Asia/Kathmandu', 18, 0, 0],
    'summer birthday in New York' => ['5080615401233', '2026-06-15 00:30 America/New_York', 18, 0, 0],
    'night before the summer birthday in New York' => ['5080615401233', '2026-06-14 23:30 America/New_York', 17, 11, 30],
    'five-digit reference year' => ['5081204401231', '+10001-07-15 UTC', 7992, 7, 11],
]);

it('a reference before the birth date yields age 0, never a positive age (DateInterval::invert)', function (): void {
    // 'S=1 M 1985 Alba 01' => 1850314011238, born 1985-03-14. A reference decades
    // before birth must not report the absolute |diff| as a positive age.
    $cnp = Cnp::parse(TestVectors::VALID_CNPS['S=1 M 1985 Alba 01']);
    $beforeBirth = new DateTimeImmutable('1900-01-01', new DateTimeZone('UTC'));

    expect($cnp->getAgeInYears($beforeBirth))->toBe(0)
        ->and($cnp->getAge($beforeBirth)->years)->toBe(0)
        ->and($cnp->getAge($beforeBirth)->months)->toBe(0)
        ->and($cnp->getAge($beforeBirth)->days)->toBe(0)
        ->and($cnp->isAdult(at: $beforeBirth))->toBeFalse()
        ->and($cnp->isMinor(at: $beforeBirth))->toBeFalse()
        ->and($cnp->canVote(at: $beforeBirth))->toBeFalse()
        ->and($cnp->hasIdentityCard(at: $beforeBirth))->toBeFalse();
});

it('one day before birth is still before birth → age 0, neither adult nor minor', function (): void {
    $cnp = Cnp::parse(TestVectors::VALID_CNPS['S=1 M 1985 Alba 01']); // born 1985-03-14
    $dayBefore = new DateTimeImmutable('1985-03-13', new DateTimeZone('UTC'));

    expect($cnp->getAgeInYears($dayBefore))->toBe(0)
        ->and($cnp->isAdult(at: $dayBefore))->toBeFalse()
        ->and($cnp->isMinor(at: $dayBefore))->toBeFalse();
});

it('on the birth date itself the person exists: age 0 and a minor', function (): void {
    $cnp = Cnp::parse(TestVectors::VALID_CNPS['S=1 M 1985 Alba 01']); // born 1985-03-14
    $atBirth = new DateTimeImmutable('1985-03-14', new DateTimeZone('UTC'));

    expect($cnp->getAgeInYears($atBirth))->toBe(0)
        ->and($cnp->isAdult(at: $atBirth))->toBeFalse()
        ->and($cnp->isMinor(at: $atBirth))->toBeTrue();
});

it('marks an S=7/8 birth date as inferred and exposes both readings', function (): void {
    // S=7/8 identifies a foreign resident, NOT a century: the legislative portal
    // defines them as "pentru persoanele străine rezidente în România" and, unlike
    // S=1-6, attaches no century. getBirthDate() therefore returns a policy choice
    // that MOVES as the reference date crosses the anniversary — the same stored
    // number decoded 1926-04-18 on 17 April and 2026-04-18 on 18 April. The verdict
    // was never wrong; the exact-date return type was overclaiming.
    $before = Cnp::parse('7260418122001', new DateTimeImmutable('2026-04-17', new DateTimeZone('UTC')));
    $after = Cnp::parse('7260418122001', new DateTimeImmutable('2026-04-18', new DateTimeZone('UTC')));

    expect($before->centuryIsInferred)->toBeTrue()
        ->and($after->centuryIsInferred)->toBeTrue()
        ->and($before->getBirthDate()->format('Y-m-d'))->toBe('1926-04-18')
        ->and($after->getBirthDate()->format('Y-m-d'))->toBe('2026-04-18')
        // ...and the ambiguity is now visible rather than collapsed.
        ->and(array_map(
            static fn (DateTimeImmutable $d): string => $d->format('Y-m-d'),
            $after->getBirthDateCandidates(),
        ))->toBe(['2026-04-18', '1926-04-18']);
});

it('exports whether the century is inferred, with every birth-date reading', function (): void {
    // The MAI's statement of the CNP structure gives S "sexul și secolul" for 1-6
    // only, so for S=7/8 the century, and with it the birth date, age and century the
    // export carries, is the library's inference. toArray()/toObject() exported those
    // values without the flag the object itself exposes, so a consumer of the export
    // saw an inferred century as a fact.
    $foreign = Cnp::parse('7260418122001', new DateTimeImmutable('2026-04-18', new DateTimeZone('UTC')));
    $arr = $foreign->toArray();

    expect($arr['centuryIsInferred'])->toBeTrue()
        ->and($arr['birthDateCandidates'])->toBe(['2026-04-18', '1926-04-18'])
        ->and($arr['birthDate'])->toBe('2026-04-18')
        ->and($foreign->toObject()->centuryIsInferred)->toBeTrue();

    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $citizen = Cnp::parse('1850314011238', $now)->toArray($now);

    expect($citizen['centuryIsInferred'])->toBeFalse()
        ->and($citizen['birthDateCandidates'])->toBe(['1985-03-14']);
});

it('reports a citizen CNP birth date as certain — S=1..6 encodes the century', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $cnp = Cnp::parse('1850314011238', $now);

    expect($cnp->centuryIsInferred)->toBeFalse()
        ->and($cnp->getBirthDateCandidates())->toBe([$cnp->getBirthDate()]);
});

/*
 * The age helpers' reference instant (Deterministic generation and time): one instant PER CALL.
 *
 * An earlier change diagnosed a real defect — isMinor() calls existsAt() AND
 * isAdult(), and when each defaulted to its own fresh clock read the two could
 * straddle a midnight and disagree — and then over-corrected, by defaulting the
 * age helpers to $this->reference, the instant the CONSTRUCTOR ran. That froze
 * every object at its construction time: a CNP built with now: 2020-01-01
 * reported age 94 where the call-time answer is 101, permanently, with
 * isAdult()/isMinor()/canVote()/hasIdentityCard() inheriting it.
 *
 * Age and eligibility helpers use the supplied reference instant or the current time.
 */
it('honours a supplied instant coherently across every age and eligibility helper', function (): void {
    // A reference well away from the real "now", so any helper that ignored the
    // argument and read a clock instead would diverge visibly.
    $ref = new DateTimeImmutable('2030-06-15', new DateTimeZone('UTC'));
    $cnp = Cnp::parse(TestVectors::AGE_BOUNDARY_CNPS['18_exact'], now: $ref); // born 2008-06-15

    expect($cnp->getAgeInYears($ref))->toBe(22)
        ->and($cnp->getAge($ref)->years)->toBe(22)
        ->and($cnp->getAgeAt($ref)->years)->toBe(22)
        ->and($cnp->isAdult(at: $ref))->toBeTrue()
        ->and($cnp->isMinor(at: $ref))->toBeFalse()
        ->and($cnp->canVote(at: $ref))->toBeTrue()
        ->and($cnp->hasIdentityCard(at: $ref))->toBeTrue()
        // Once born, minority and adulthood are complementary on the same day.
        ->and($cnp->isMinor(at: $ref))->toBe(! $cnp->isAdult(18, $ref));

    // ...and construction-time determinism is untouched: the century resolution
    // still answers about the injected instant, not about now.
    expect($cnp->getBirthDate()->format('Y-m-d'))->toBe('2008-06-15');
});

it('defaults age to the current UTC civil day in any server timezone', function (): void {
    $cnp = Cnp::parse('5081204401231', now: new DateTimeImmutable('2008-12-04 UTC'));
    $utc = new DateTimeZone('UTC');
    $expected = static function (DateTimeImmutable $day) use ($cnp): array {
        $diff = $cnp->getBirthDate()->diff($day);

        return [$diff->y, $diff->m, $diff->d];
    };
    $originalZone = date_default_timezone_get();
    try {
        foreach (['Etc/GMT+12', 'Pacific/Kiritimati'] as $zone) {
            date_default_timezone_set($zone);
            $before = new DateTimeImmutable('today', $utc);
            $age = $cnp->getAge();
            $years = $cnp->getAgeInYears();
            $minor = $cnp->isMinor();
            $adult = $cnp->isAdult();
            $after = new DateTimeImmutable('today', $utc);
            // Either UTC day is legitimate when the calls straddle midnight.
            $possible = [$expected($before), $expected($after)];
            $possibleYears = array_column($possible, 0);
            expect($possible)->toContain([$age->years, $age->months, $age->days])
                ->and($possibleYears)->toContain($years)
                ->and(array_map(static fn (int $y): bool => $y < 18, $possibleYears))->toContain($minor)
                ->and(array_map(static fn (int $y): bool => $y >= 18, $possibleYears))->toContain($adult);
        }
    } finally {
        date_default_timezone_set($originalZone);
    }
});

it('defaults every eligibility helper to call time, so a holder who came of age after construction is an adult now', function (): void {
    // The subject must be one for whom the construction instant and the call time
    // disagree: someone who turned 18 after the object was built is a minor at
    // that instant and an adult now (Deterministic generation and time).
    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $eighteenYearsAgo = $now->modify('-18 years')->modify('+1 day');

    $cnp = Cnp::fake(
        birthDate: $eighteenYearsAgo->modify('-1 day'),
        seed: 7,
        now: $now,
    );

    // Built against an instant one day BEFORE this person's 18th birthday...
    $dayBefore = $cnp->getBirthDate()->modify('+18 years')->modify('-1 day');
    $frozen = Cnp::parse($cnp->value(), now: $dayBefore);

    expect($frozen->isAdult(18, at: $dayBefore))->toBeFalse()   // at the construction instant: not yet
        ->and($frozen->isAdult())->toBeTrue()                    // now: yes
        ->and($frozen->canVote())->toBeTrue()
        ->and($frozen->isMinor())->toBeFalse()
        ->and($frozen->hasIdentityCard())->toBeTrue();
});

it('lists only past or present century readings at its construction reference', function (): void {
    $at = new DateTimeImmutable('2026-06-15 UTC');
    $cnp = new Cnp('7270418122008', now: $at);
    expect($cnp->toArray($at)['birthDateCandidates'])->toBe(['1927-04-18']);
});
