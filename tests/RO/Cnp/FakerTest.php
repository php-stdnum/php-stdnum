<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\RO\Cnp\Cnp;
use Stdnum\RO\Cnp\Enum\Gender;
use Stdnum\Support\Random;
use Stdnum\Tests\RO\Cnp\TestVectors;

it('mulberry32 produces the documented float vector for seed=42', function (): void {
    $rng = new Random(42);
    foreach (TestVectors::MULBERRY32_SEED_42_FIRST_10_FLOATS as $expected) {
        expect($rng->nextFloat())->toBe($expected);
    }
});

it('mulberry32 produces the documented int vector for seed=42 / range [0,99]', function (): void {
    $rng = new Random(42);
    foreach (TestVectors::MULBERRY32_SEED_42_FIRST_10_INTS_0_99 as $expected) {
        expect($rng->nextInt(0, 99))->toBe($expected);
    }
});

it('mulberry32 reproduces seed=123 sequence (pinned smoke check)', function (): void {
    $rng = new Random(123);
    foreach (TestVectors::MULBERRY32_SEED_123_FIRST_10_FLOATS as $expected) {
        expect($rng->nextFloat())->toBe($expected);
    }
});

it('Cnp::fake(seed:42, now:2026-06-15) produces the documented string', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $cnp = Cnp::fake(seed: 42, now: $now);
    expect($cnp->value)->toBe(TestVectors::FAKER_SEED_42_DEFAULTS);
});

it('Cnp::fake(seed:123, now:2026-06-15) produces the documented string', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $cnp = Cnp::fake(seed: 123, now: $now);
    expect($cnp->value)->toBe(TestVectors::FAKER_SEED_123_DEFAULTS);
});

it('Cnp::fake honours gender + minAge + maxAge constraints under a seed', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $cnp = Cnp::fake(
        gender: Gender::Female,
        minAge: 25,
        maxAge: 30,
        seed: 1,
        now: $now,
    );
    expect($cnp->value)->toBe(TestVectors::FAKER_FEMALE_25_30_SEED_1);
    expect($cnp->gender)->toBe(Gender::Female);
    $age = $cnp->getAgeInYears($now);
    expect($age)->toBeGreaterThanOrEqual(25);
    expect($age)->toBeLessThanOrEqual(30);
});

it('100 sequential fake() calls produce distinct CNPs (no near-collisions)', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $seen = [];
    for ($i = 0; $i < 100; $i++) {
        $seen[] = Cnp::fake(seed: 1000 + $i, now: $now)->value;
    }
    expect(count(array_unique($seen)))->toBe(100);
});

it('unseeded fake() yields valid CNPs', function (): void {
    $cnp = Cnp::fake();
    expect(Cnp::isValid($cnp->value))->toBeTrue();
});

it('draws ordinary counties and sequences 001–999 across a seed sweep', function (): void {
    // The old draw was nextInt(0,999) and seed:75 emitted 000; the domain is
    // 001-999, so no seed may ever produce a 000 sequence now.
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $counties = [];
    for ($seed = 0; $seed < 500; $seed++) {
        $cnp = Cnp::fake(seed: $seed, now: $now);
        $counties[] = $cnp->county->code;
        expect($cnp->sequenceNumber)->toBeGreaterThanOrEqual(1)
            ->and($cnp->sequenceNumber)->toBeLessThanOrEqual(999);
    }
    $counties = array_unique($counties);
    sort($counties, SORT_STRING);
    $ordinary = array_map(static fn (int $code): string => sprintf('%02d', $code), range(1, 46));
    expect($counties)->toBe([...$ordinary, '51', '52', '70']);

    // This seed exercises the lower endpoint of the assigned sequence range.
    $faked = Cnp::fake(seed: 75, now: $now);
    expect($faked->value())->toBe('1291215430014')
        ->and($faked->sequenceNumber)->toBe(1);
});

it('Cnp::fake with explicit birthDate keeps that birthDate', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $birthDate = new DateTimeImmutable('1990-04-10', new DateTimeZone('UTC'));
    $cnp = Cnp::fake(birthDate: $birthDate, seed: 99, now: $now);
    expect($cnp->birthDate->format('Y-m-d'))->toBe('1990-04-10');
});

it('Cnp::fake respects an explicit county code', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $cnp = Cnp::fake(county: '22', seed: 5, now: $now);
    expect($cnp->county->code)->toBe('22');
    expect($cnp->county->name)->toBe('Iași');
});

it('Cnp::fake produces an S=7,8 CNP when foreignResident=true', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $cnp = Cnp::fake(
        foreignResident: true,
        birthDate: new DateTimeImmutable('1985-04-18', new DateTimeZone('UTC')),
        gender: Gender::Male,
        seed: 7,
        now: $now,
    );
    expect((int) $cnp->value[0])->toBe(7);
    expect($cnp->isForeignResident())->toBeTrue();
});

/*
 * Intersect the age window with dates representable by the selected CNP profile
 * before drawing. Every permitted seed must produce a date that round-trips.
 */

/** A seeded CNP for each of $seeds, or the first failure. @return array{list<Cnp>, list<string>} */
function cnpsOver(Closure $fake, int $seeds): array
{
    $cnps = [];
    $failures = [];
    for ($seed = 0; $seed < $seeds; $seed++) {
        try {
            $cnps[] = $fake($seed);
        } catch (Throwable $e) {
            $failures[] = sprintf('seed %d: %s: %s', $seed, $e::class, $e->getMessage());
        }
    }

    return [$cnps, $failures];
}

it('produces a foreign-resident CNP for every seed, born within the 100 years its digits can be read back in', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));

    [$cnps, $failures] = cnpsOver(static fn (int $seed): Cnp => Cnp::fake(foreignResident: true, seed: $seed, now: $now), 300);

    expect($failures)->toBe([])
        ->and(array_filter($cnps, static fn (Cnp $c): bool => ! in_array($c->value[0], ['7', '8'], true)
            || $c->getBirthDate()->format('Y-m-d') < '1926-06-16'
            || ! Cnp::isValid($c->value, now: $now)))->toBe([]);
});

it('keeps every foreign-resident CNP the single-draw faker produced (golden master)', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));

    expect(Cnp::fake(foreignResident: true, seed: 2, now: $now)->value)->toBe('8580413145388')
        ->and(Cnp::fake(foreignResident: true, seed: 7, now: $now)->value)->toBe('7310918526991');
});

it('refuses a foreign-resident birth date the digits would read back a century later, and accepts the day after', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));

    // 1926-06-15 is encoded as YY=26, which reads back as 2026-06-15 (not in the future at 2026-06-15).
    expect(fn () => Cnp::fake(foreignResident: true, birthDate: new DateTimeImmutable('1926-06-15', new DateTimeZone('UTC')), seed: 1, now: $now))
        ->toThrow(InvalidArgumentException::class, 'reads back as 2026-06-15')
        ->and(Cnp::fake(foreignResident: true, birthDate: new DateTimeImmutable('1926-06-16', new DateTimeZone('UTC')), seed: 1, now: $now)->getBirthDate()->format('Y-m-d'))
        ->toBe('1926-06-16');
});

it('keeps explicit county 47 and 48 age-window draws within the historical construction limit', function (string $county): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));

    [$cnps, $failures] = cnpsOver(static fn (int $seed): Cnp => Cnp::fake(county: $county, seed: $seed, now: $now), 200);

    expect($failures)->toBe([])
        ->and(array_filter($cnps, static fn (Cnp $c): bool => $c->county->code !== $county
            || $c->getBirthDate()->format('Y-m-d') > '1979-08-03'))->toBe([]);
})->with(['47', '48']);

it('constructs the requested historical birth date in the selected county', function (string $birth, string $county, bool $foreign): void {
    $now = new DateTimeImmutable('2026-12-04 UTC');
    $cnp = Cnp::fake(
        birthDate: new DateTimeImmutable($birth.' UTC'),
        county: $county,
        foreignResident: $foreign,
        seed: 42,
        now: $now,
    );

    expect($cnp->county->code)->toBe($county)
        ->and($cnp->isForeignResident())->toBe($foreign)
        ->and(Cnp::parse($cnp->value, now: $now)->getBirthDate()->format('Y-m-d'))->toBe($birth);
})->with([
    ['1908-06-15', '47', false],
    ['1908-06-15', '48', true],
    ['1926-12-05', '47', true],
    ['1979-08-03', '47', false],
    ['1979-08-03', '48', false],
]);

it('refuses an impossible county request before consuming the unseeded MT draw', function (array $request, string $message): void {
    $now = new DateTimeImmutable('2026-12-04 UTC');
    if (isset($request['birthDate'])) {
        $request['birthDate'] = new DateTimeImmutable($request['birthDate'].' UTC');
    }

    try {
        mt_srand(4728);
        $control = mt_rand();
        mt_srand(4728);
        expect(fn () => Cnp::fake(...$request, now: $now))->toThrow(InvalidArgumentException::class, $message);
        expect(mt_rand())->toBe($control);
    } finally {
        mt_srand();
    }
})->with([
    'foreign 47 would select 2008' => [['county' => '47', 'foreignResident' => true, 'birthDate' => '1908-06-15'], 'reads back as 2008-06-15'],
    'every foreign 47 in the requested window changes century' => [['county' => '47', 'foreignResident' => true, 'minAge' => 118, 'maxAge' => 118], 'no birth date in that window'],
    'every date in the requested window exceeds the construction limit' => [['county' => '47', 'minAge' => 18, 'maxAge' => 18], 'no birth date in that window'],
]);

it('keeps every sector-47 CNP the single-draw faker produced (golden master)', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));

    expect(Cnp::fake(county: '47', seed: 0, now: $now)->value)->toBe('1250628472249');
});

it('produces a CNP for every seed at reference dates near the ends of the 1800-2099 century table', function (string $iso, string $first, string $last): void {
    $now = new DateTimeImmutable($iso, new DateTimeZone('UTC'));

    [$cnps, $failures] = cnpsOver(static fn (int $seed): Cnp => Cnp::fake(seed: $seed, now: $now), 200);

    expect($failures)->toBe([])
        ->and(array_filter($cnps, static fn (Cnp $c): bool => $c->getBirthDate()->format('Y-m-d') < $first
            || $c->getBirthDate()->format('Y-m-d') > $last))->toBe([]);
})->with([
    'the 1800s seam' => ['1850-06-15', '1800-01-01', '1850-06-15'],
    'the first day of the table' => ['1800-03-01', '1800-01-01', '1800-03-01'],
    'past the 2000s' => ['2150-06-15', '2049-06-16', '2099-12-31'],
]);

it('keeps every CNP the single-draw faker produced near the ends of the table (golden master)', function (): void {
    expect(Cnp::fake(seed: 5, now: new DateTimeImmutable('1850-06-15', new DateTimeZone('UTC')))->value)->toBe('4270703116231')
        ->and(Cnp::fake(seed: 0, now: new DateTimeImmutable('2150-06-15', new DateTimeZone('UTC')))->value)->toBe('5490628111471');
});

it('produces a CNP for every seed of an age window the old draw could not compute', function (int $maxAge): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));

    [$cnps, $failures] = cnpsOver(static fn (int $seed): Cnp => Cnp::fake(maxAge: $maxAge, seed: $seed, now: $now), 50);

    expect($failures)->toBe([])
        ->and($cnps)->toHaveCount(50);
})->with([
    'maxAge + 1 is not an int' => [PHP_INT_MAX],
    'the timestamp difference overflows' => [292277024682],
    'the timestamps wrap out of order' => [1000000000000000],
]);

it('draws a CNP birth date across the carried interval when the raw age window overflows', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));

    // The 82,711 dates start on 1800-01-01. The second Mulberry32 words for
    // seeds 0 and 42 select offsets 27 and 37,078 after the gender draw.
    expect(Cnp::fake(maxAge: 584554049318, seed: 0, now: $now)->getBirthDate()->format('Y-m-d'))->toBe('1800-01-28')
        ->and(Cnp::fake(maxAge: 584554049318, seed: 42, now: $now)->getBirthDate()->format('Y-m-d'))->toBe('1901-07-09')
        // On the first day of the century table, the only birth date a CNP carries is that day.
        ->and(Cnp::fake(maxAge: PHP_INT_MAX, seed: 4, now: new DateTimeImmutable('1800-01-01', new DateTimeZone('UTC')))->getBirthDate()->format('Y-m-d'))
        ->toBe('1800-01-01');
});

it('refuses, with one InvalidArgumentException for every seed, an age window no CNP can carry', function (array $request, string $message): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));

    $refusals = [];
    for ($seed = 0; $seed < 25; $seed++) {
        try {
            $refusals[] = 'returned '.Cnp::fake(...$request, seed: $seed, now: $now)->value;
        } catch (InvalidArgumentException $e) {
            $refusals[] = $e->getMessage();
        }
    }

    expect(array_values(array_unique($refusals)))->toHaveCount(1)
        ->and($refusals[0])->toContain($message);
})->with([
    'a foreign resident aged 100: the digits read back a century later' => [['foreignResident' => true, 'minAge' => 100, 'maxAge' => 100], 'no birth date in that window'],
    'county 47 for anyone under 41 exceeds the construction limit' => [['county' => '47', 'minAge' => 0, 'maxAge' => 40], 'generation uses births from 1800-01-01 to 1979-08-03'],
    'an age of 584,554,049,289 years: the old window wrapped the timestamp and drew 1990' => [['minAge' => 584554049289, 'maxAge' => 584554049289], 'no birth date in that window'],
]);

it('refuses a future birth date with InvalidArgumentException, as every faker does, not with InvalidCnpException', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));

    $thrown = null;
    try {
        Cnp::fake(birthDate: $now->modify('+1 day'), seed: 3, now: $now);
    } catch (Throwable $e) {
        $thrown = $e;
    }

    expect($thrown)->toBeInstanceOf(InvalidArgumentException::class)
        ->and($thrown?->getMessage())->toContain('future birth date 2026-06-16');
});

it('encodes each century and sex with its own S digit', function (bool $foreign, Gender $gender, string $birth, string $s): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
    $cnp = Cnp::fake(gender: $gender, birthDate: new DateTimeImmutable($birth, new DateTimeZone('UTC')), foreignResident: $foreign, seed: 1, now: $now);

    expect($cnp->value[0])->toBe($s)
        ->and($cnp->gender)->toBe($gender)
        ->and($cnp->getBirthDate()->format('Y-m-d'))->toBe($birth);
})->with([
    'male, 1800s' => [false, Gender::Male, '1850-03-01', '3'],
    'female, 1800s' => [false, Gender::Female, '1850-03-01', '4'],
    'male, 1900s' => [false, Gender::Male, '1950-03-01', '1'],
    'female, 1900s' => [false, Gender::Female, '1950-03-01', '2'],
    'male, 2000s' => [false, Gender::Male, '2010-03-01', '5'],
    'female, 2000s' => [false, Gender::Female, '2010-03-01', '6'],
    'male foreign resident' => [true, Gender::Male, '1985-04-18', '7'],
    'female foreign resident' => [true, Gender::Female, '1985-04-18', '8'],
]);

it('draws the sex from the seed as the single-draw faker did (golden master)', function (): void {
    // Seed 14's first draw is 0.448: male among two outcomes, which the draw is.
    $cnp = Cnp::fake(seed: 14, now: new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC')));

    expect($cnp->value)->toBe('1680618263548')
        ->and($cnp->gender)->toBe(Gender::Male);
});

it('names what the number would do instead when it refuses a birth date', function (array $request, string $now, string $message): void {
    $utc = new DateTimeZone('UTC');
    $request['birthDate'] = new DateTimeImmutable($request['birthDate'], $utc);

    expect(fn () => Cnp::fake(...$request, seed: 1, now: new DateTimeImmutable($now, $utc)))
        ->toThrow(new InvalidArgumentException($message));
})->with([
    'county 47 beyond its construction limit' => [['county' => '47', 'birthDate' => '1979-08-04'], '2026-12-04', 'Faker only generates birth dates through 1979-08-03 for county 47.'],
    'county 48 beyond its compatibility boundary' => [['county' => '48', 'birthDate' => '1979-08-04'], '2026-12-04', 'Faker cannot produce a CNP in county 48 for birth date 1979-08-04 at now=2026-12-04: the number that encodes it is refused as defunct_county (it carries births from 1800-01-01 to 1979-08-03).'],
    'sector 47, last day of the table' => [['county' => '47', 'birthDate' => '2099-06-15'], '2150-06-15', 'Faker only generates birth dates through 1979-08-03 for county 47.'],
    'a foreign resident a century back' => [['foreignResident' => true, 'birthDate' => '1926-06-15'], '2026-06-15', 'Faker cannot produce a foreign-resident CNP for birth date 1926-06-15 at now=2026-06-15: the number that encodes it reads back as 2026-06-15 (it carries births from 1800-01-01 to 2099-12-31; S=7/8 carry no century, so a number is read as its most recent non-future century).'],
    'a foreign resident born in 1800' => [['foreignResident' => true, 'birthDate' => '1800-06-15'], '2026-06-15', 'Faker cannot produce a foreign-resident CNP for birth date 1800-06-15 at now=2026-06-15: the number that encodes it reads back as 2000-06-15 (it carries births from 1800-01-01 to 2099-12-31; S=7/8 carry no century, so a number is read as its most recent non-future century).'],
    'the day before the table' => [['birthDate' => '1799-12-31'], '2026-06-15', 'Faker cannot produce a CNP for year 1799 (out of supported 1800-2099 range).'],
    'the day after the table' => [['birthDate' => '2100-01-01'], '2150-06-15', 'Faker cannot produce a CNP for year 2100 (out of supported 1800-2099 range).'],
]);

it('names what a CNP carries when it refuses an age window', function (array $request, string $message): void {
    expect(fn () => Cnp::fake(...$request, seed: 1, now: new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'))))
        ->toThrow(new InvalidArgumentException($message));
})->with([
    'a foreign resident aged 100' => [['foreignResident' => true, 'minAge' => 100, 'maxAge' => 100], 'Faker cannot produce a foreign-resident CNP whose age at now=2026-06-15 is in [100, 100]: no birth date in that window can be encoded so that it reads back as itself (it carries births from 1800-01-01 to 2099-12-31; S=7/8 carry no century, so a number is read as its most recent non-future century).'],
    'sector 47 for anyone under 41' => [['county' => '47', 'minAge' => 0, 'maxAge' => 40], 'Faker cannot produce a CNP in county 47 whose age at now=2026-06-15 is in [0, 40]: no birth date in that window can be generated with exact read-back (generation uses births from 1800-01-01 to 1979-08-03).'],
]);
