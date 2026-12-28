<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Carbon\CarbonImmutable;
use Stdnum\PL\Pesel\Enum\Sex;
use Stdnum\PL\Pesel\Pesel;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\RO\Cnp\Enum\Gender;
use Stdnum\Support\Fake;
use Stdnum\Support\Random;

it('carries the written birth day in CNP and PESEL when their dates have a presentation formatter', function (): void {
    $now = (new CarbonImmutable('2026-06-15 00:15:00', new DateTimeZone('+14:00')))
        ->settings(['formatFunction' => 'isoFormat']);
    $birth = (new CarbonImmutable('2026-06-15 23:45:00', new DateTimeZone('-11:00')))
        ->settings(['formatFunction' => 'isoFormat']);

    try {
        $cnp = Cnp::fake(birthDate: $birth, gender: Gender::Male, seed: 42, now: $now);
        $pesel = Pesel::fake(birthDate: $birth, sex: Sex::Male, seed: 42, now: $now);
    } catch (InvalidArgumentException $error) {
        $this->fail('Both identifiers carry this civil day: '.$error->getMessage());
    }

    expect($cnp->getBirthDate()->format('Y-m-d H:i:s e'))->toBe('2026-06-15 00:00:00 UTC')
        ->and($pesel->getBirthDate()->format('Y-m-d H:i:s e'))->toBe('2026-06-15 00:00:00 UTC');
});

/*
 * The age-window boundary gate.
 *
 * `fake(minAge: …, maxAge: …)` must draw a birth date whose CIVIL age at the
 * reference instant lies in [minAge, maxAge] — on EVERY reference date, including
 * 29 February, and for leap target years. An earlier repair anchored a Feb-29 `now`
 * to Feb 28 for BOTH endpoints; that is correct for the young end (`latest`) but
 * makes the old end (`earliest = anchor - (maxAge+1)y + 1d`) land on a leap
 * 29 February whose civil age is exactly `maxAge + 1` — a person one year too old
 * drawn from `maxAge:N`, for ~30 of the 121 maxAge values on any Feb-29 date.
 *
 * The oracle here is an INDEPENDENT civil-age function, authored from the
 * definition BirthDate uses (compare the [y, m, d] tuples), not copied from the
 * code under test (a test generated from the code under test is not evidence).
 * It asserts the observable PROPERTY (age in range), never the
 * internal endpoint arithmetic.
 */

/**
 * Civil age of $birth as of $now: full years elapsed, with the birthday falling
 * where the [year, month, day] tuple comparison puts it (so a 29-Feb birth ages
 * on 1 March in a non-leap year — the exact convention {@see \Stdnum\Support\BirthDate}
 * decides the future check on). Independent of Fake.php.
 */
function boundaryCivilAge(DateTimeImmutable $birth, DateTimeImmutable $now): int
{
    $age = (int) $now->format('Y') - (int) $birth->format('Y');
    if ([(int) $now->format('n'), (int) $now->format('j')]
        < [(int) $birth->format('n'), (int) $birth->format('j')]) {
        $age--;
    }

    return $age;
}

it('finds both ends of a one-year age window across year zero and the Gregorian century cycle', function (int $age, string $first, string $last): void {
    $utc = new DateTimeZone('UTC');
    $now = new DateTimeImmutable('2024-02-29', $utc);
    $window = Fake::carriedAgeWindow($now, $age, $age, new DateTimeImmutable('-1000-01-01', $utc), $now, static fn (DateTimeImmutable $day): bool => true);

    expect($window)->toEqual([new DateTimeImmutable($first, $utc), new DateTimeImmutable($last, $utc)])
        ->and(array_map(static fn (DateTimeImmutable $birth): int => boundaryCivilAge($birth, $now), $window ?? []))->toBe([$age, $age]);
})->with([
    'year zero at the oldest boundary' => [2023, '0000-03-01', '0001-02-28'],
    'year zero at the youngest boundary' => [2024, '-0001-03-01', '0000-02-29'],
    'negative leap year' => [2028, '-0005-03-01', '-0004-02-29'],
    'negative nonleap century' => [2124, '-0101-03-01', '-0100-02-28'],
    'negative leap century' => [2424, '-0401-03-01', '-0400-02-29'],
]);

it('finds the leap day of year zero when only the last two days of the age window are carried', function (): void {
    $utc = new DateTimeZone('UTC');
    $now = new DateTimeImmutable('0000-03-01', $utc);
    $from = new DateTimeImmutable('0000-02-28', $utc);
    $carries = static fn (DateTimeImmutable $day): bool => $day->format('Y-m-d') >= '0000-02-29';
    $window = Fake::carriedAgeWindow($now, 0, PHP_INT_MAX, $from, $now, $carries);
    if ($window === null) {
        $this->fail('The window includes February 29 and March 1.');
    }

    // Seed zero draws the first of the two carried days.
    $birth = Fake::carriedBirthDateInAgeRange(new Random(0), $now, 0, PHP_INT_MAX, $window, $carries);
    expect($birth->format('Y-m-d'))->toBe('0000-02-29');
});

it('carries the seeded day from the complete age window into CNP and PESEL', function (int $maxAge, int $seed, string $expected): void {
    $now = new DateTimeImmutable('2024-02-29', new DateTimeZone('UTC'));
    // The first Mulberry32 number selects a day between 1 March of the year 2023 - maxAge and the
    // reference day. For each age, a first day that is one too early or too late moves one of the two.
    $cnp = Cnp::fake(gender: Gender::Male, minAge: 0, maxAge: $maxAge, seed: $seed, now: $now);
    $pesel = Pesel::fake(sex: Sex::Male, minAge: 0, maxAge: $maxAge, seed: $seed, now: $now);

    expect($cnp->getBirthDate()->format('Y-m-d'))->toBe($expected)
        ->and($pesel->getBirthDate()->format('Y-m-d'))->toBe($expected);
})->with([
    'from year zero, a leap year' => [2023, 167, '1895-10-31'],
    'from year zero, second seed' => [2023, 329, '1815-02-01'],
    'from a negative leap year' => [2027, 180, '1887-11-18'],
    'from a negative leap year, second seed' => [2027, 107, '1924-04-04'],
    'from a negative century that is no leap year' => [2123, 405, '1823-12-10'],
    'from a negative century that is no leap year, second seed' => [2123, 182, '1950-10-27'],
    'from a negative century that is a leap year' => [2423, 848, '2012-11-13'],
    'from a negative century that is a leap year, second seed' => [2423, 36, '1917-11-22'],
]);

it('carries the direct or fallback date from an age range wider than one Mulberry32 word', function (int $seed, string $expected): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));
    $cnp = Cnp::fake(gender: Gender::Male, minAge: 0, maxAge: 12000000, seed: $seed, now: $now);
    $pesel = Pesel::fake(sex: Sex::Male, minAge: 0, maxAge: 12000000, seed: $seed, now: $now);

    expect($cnp->getBirthDate()->format('Y-m-d'))->toBe($expected)
        ->and($pesel->getBirthDate()->format('Y-m-d'))->toBe($expected);
})->with([
    // The direct window has 4,382,910,365 days. Both encodings can carry 1800-01-01..2026-06-15.
    'fallback on both streams' => [42, '1901-07-09'],
    'wide draw falls outside the encoding' => [1951, '1839-03-02'],
    'wide draw lies inside the encoding' => [135413, '2019-08-26'],
]);

it('samples the carried interval when the oldest requested birthday is unrepresentable', function (int $oldestAge): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));
    // 71,754 days from 1800-01-01 through 1996-06-15. Specifying sex makes date the first draw.
    foreach ([879806 => '1800-01-01', 0 => '1852-05-05', 42 => '1918-02-03', 226882 => '1996-06-15'] as $seed => $expected) {
        $cnp = Cnp::fake(gender: Gender::Male, minAge: 30, maxAge: $oldestAge, seed: $seed, now: $now);
        $pesel = Pesel::fake(sex: Sex::Male, minAge: 30, maxAge: $oldestAge, seed: $seed, now: $now);

        expect($cnp->getBirthDate()->format('Y-m-d'))->toBe($expected)
            ->and($pesel->getBirthDate()->format('Y-m-d'))->toBe($expected);
    }
})->with([
    'oldest endpoint formerly wrapped onto the youngest day' => 35197752967722426,
    'oldest endpoint formerly wrapped after the youngest day' => 374450710100788471,
    'maximum integer age' => PHP_INT_MAX,
]);

it('distinguishes the birthday on the first UTC day from the preceding civil day', function (): void {
    $utc = new DateTimeZone('UTC');
    $first = new DateTimeImmutable('-292277022657-01-28', $utc);
    $before = new DateTimeImmutable('2026-01-27', $utc);
    $birthday = new DateTimeImmutable('2026-01-28', $utc);
    $age = 292277024683;
    $carries = static fn (DateTimeImmutable $date): bool => true;

    expect(Fake::carriedAgeWindow($before, $age, $age, $first, $before, $carries))->toBeNull()
        ->and(Fake::carriedAgeWindow($birthday, $age, $age, $first, $birthday, $carries))->toEqual([$first, $first]);

    $window = Fake::carriedAgeWindow($before, $age - 1, $age - 1, $first, $before, $carries);
    if ($window === null) {
        $this->fail('Every birth date of this age has a UTC midnight that PHP represents.');
    }
    expect(Fake::carriedBirthDateInAgeRange(new Random(879806), $before, $age - 1, $age - 1, $window, $carries))->toEqual($first);
});

/*
 * ---- Deterministic reproductions of the leap-day defect (RED on the pre-fix Fake)
 * The exact cells: seed 0 on 2024-02-29 draws the earliest (offset
 * 0) date 1924-02-29, whose civil age is 100 — one above maxAge 99 — in BOTH
 * faker date types. These are single deterministic calls, so the RED is not
 * probabilistic.
 */
it('a leap-day reference never yields a civil age above maxAge (both faker types)', function (int $min, int $max, int $seed): void {
    $now = new DateTimeImmutable('2024-02-29', new DateTimeZone('UTC'));

    $pesel = Pesel::fake(minAge: $min, maxAge: $max, seed: $seed, now: $now);
    $cnp = Cnp::fake(minAge: $min, maxAge: $max, seed: $seed, now: $now);

    $peselAge = boundaryCivilAge($pesel->getBirthDate(), $now);
    $cnpAge = boundaryCivilAge($cnp->getBirthDate(), $now);

    expect($peselAge)->toBeGreaterThanOrEqual($min)->toBeLessThanOrEqual($max)
        ->and($cnpAge)->toBeGreaterThanOrEqual($min)->toBeLessThanOrEqual($max);
})->with([
    'maxAge 99, seed 0'  => [99, 99, 0],
    'range 98..99, seed 0' => [98, 99, 0],
    'maxAge 95, seed 0'  => [95, 95, 0],
    'maxAge 91, seed 0'  => [91, 91, 0],
]);

/*
 * ---- Portability and shared primitives guard: non-leap reference draws are bit-for-bit unchanged -------
 * The fix touches only the Feb-29 endpoint arithmetic. For a non-Feb-29 `now` the
 * new computation must reproduce the exact same earliest/latest, so the PRNG draw
 * — and every pinned faker vector — is preserved. These pins fail if the
 * fix perturbs the ordinary path.
 */
it('does not change a non-leap-day draw (Portability and shared primitives)', function (): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));
    $cnp = Cnp::fake(gender: Gender::Male, minAge: 0, maxAge: 100, seed: 42, now: $now);
    $pesel = Pesel::fake(sex: Sex::Male, minAge: 0, maxAge: 100, seed: 42, now: $now);

    expect($cnp->getBirthDate()->format('Y-m-d H:i:s e'))->toBe('1986-03-02 00:00:00 UTC')
        ->and($pesel->getBirthDate()->format('Y-m-d H:i:s e'))->toBe('1986-03-02 00:00:00 UTC')
        ->and(Cnp::fake(seed: 42, now: $now)->value)->toBe('2700925426704');
});

it('reaches the first and the last day of every age window, and no day beyond them', function (): void {
    // With the sex given, the first random number selects the birth date. These two seeds give the
    // first and the last day of any window under 200,000 days, so each end is drawn deterministically.
    $firstDaySeed = 879806;
    $lastDaySeed = 226882;
    expect((new Random($firstDaySeed))->nextFloat())->toBeLessThan(1 / 200000)
        ->and((new Random($lastDaySeed))->nextFloat())->toBeGreaterThanOrEqual(1 - 1 / 200000);

    $cnp = static fn (int $min, int $max, int $seed, DateTimeImmutable $now): DateTimeImmutable => Cnp::fake(gender: Gender::Male, minAge: $min, maxAge: $max, seed: $seed, now: $now)->getBirthDate();
    $pesel = static fn (int $min, int $max, int $seed, DateTimeImmutable $now): DateTimeImmutable => Pesel::fake(sex: Sex::Male, minAge: $min, maxAge: $max, seed: $seed, now: $now)->getBirthDate();

    $windows = array_map(static fn (int $age): array => [$age, $age], range(0, 120));
    array_push($windows, [0, 100], [20, 30], [90, 103], [95, 99], [98, 99], [100, 110]);
    $cases = [];
    // Leap-day references, their neighbours, ordinary days and the ends of a year.
    foreach (['2024-02-29', '2020-02-29', '2016-02-29', '2000-02-29', '2023-02-28', '2025-03-01', '2026-02-15', '2026-03-29', '2026-06-15', '2027-01-01', '2025-12-31'] as $reference) {
        foreach ($windows as $window) {
            array_push($cases, ['CNP', $cnp, $reference, ...$window], ['PESEL', $pesel, $reference, ...$window]);
        }
    }
    // Days more than 86,399 after 1970 show a wrong number of seconds in a day. Only PESEL encodes them.
    array_push($cases, ['PESEL', $pesel, '2250-06-15', 0, 250], ['PESEL', $pesel, '2299-12-31', 0, 300]);

    $wrong = [];
    foreach ($cases as [$type, $draw, $reference, $min, $max]) {
        $now = new DateTimeImmutable($reference, new DateTimeZone('UTC'));
        $first = $draw($min, $max, $firstDaySeed, $now);
        $last = $draw($min, $max, $lastDaySeed, $now);
        $ages = [
            boundaryCivilAge($first->modify('-1 day'), $now), boundaryCivilAge($first, $now),
            boundaryCivilAge($last, $now), boundaryCivilAge($last->modify('+1 day'), $now),
        ];
        if ($ages !== [$max + 1, $max, $min, $min - 1]) {
            $wrong[] = sprintf('%s at %s, ages %d to %d: %s to %s', $type, $reference, $min, $max, $first->format('Y-m-d'), $last->format('Y-m-d'));
        }
    }

    expect($wrong)->toBe([]);
});

it('reports the actual reference date when a Faker date request is impossible', function (): void {
    $now = (new CarbonImmutable('2026-06-15 00:00:00', new DateTimeZone('UTC')))
        ->settings(['formatFunction' => 'isoFormat']);
    $tomorrow = new DateTimeImmutable('2026-06-16', new DateTimeZone('UTC'));

    expect(fn () => Cnp::fake(minAge: 300, maxAge: 300, now: $now))
        ->toThrow(InvalidArgumentException::class, 'at now=2026-06-15 ')
        ->and(fn () => Pesel::fake(minAge: 500, maxAge: 500, now: $now))
        ->toThrow(InvalidArgumentException::class, 'at now=2026-06-15 ')
        ->and(fn () => Fake::explicitBirthDate($tomorrow, $now, 'PESEL'))
        ->toThrow(InvalidArgumentException::class, 'now=2026-06-15');
});

it('refuses an unsupported reference day', function (): void {
    // Midnight UTC on 10000-01-01 has a 64-bit timestamp, outside the supported civil-date range.
    $reference = new DateTimeImmutable('@253402300800');

    expect(fn () => Cnp::fake(minAge: 0, maxAge: 0, now: $reference))
        ->toThrow(InvalidArgumentException::class, 'Faker cannot use the date 10000-01-01:')
        ->and(fn () => Pesel::fake(minAge: 0, maxAge: 0, now: $reference))
        ->toThrow(InvalidArgumentException::class, 'Faker cannot use the date 10000-01-01:');
});

it('preserves the seeded CNP and PESEL dates when the full age window first fits', function (): void {
    // On Jan 26 only the national dates can be drawn. On Jan 27 the full window fits,
    // and seed 42 first draws outside both encodings. Their fallback uses the next word.
    $dates = [];
    foreach (['2026-01-26', '2026-01-27'] as $reference) {
        $now = new DateTimeImmutable($reference, new DateTimeZone('UTC'));
        $cnp = Cnp::fake(gender: Gender::Male, minAge: 0, maxAge: 292_277_024_682, seed: 42, now: $now);
        $pesel = Pesel::fake(sex: Sex::Male, minAge: 0, maxAge: 292_277_024_682, seed: 42, now: $now);

        $dates[] = [$cnp->getBirthDate()->format('Y-m-d'), $pesel->getBirthDate()->format('Y-m-d')];
    }

    expect($dates)->toBe([
        ['1935-11-23', '1935-11-23'],
        ['1901-05-08', '1901-05-08'],
    ]);
});

it('preserves the seeded date when the first age-zero draw falls before the CNP and PESEL century tables', function (): void {
    $now = new DateTimeImmutable('1800-01-03', new DateTimeZone('UTC'));
    // Seed 1 selects 1799-08-20 from the full year, then January 1 from the three carried days.
    $cnp = Cnp::fake(gender: Gender::Male, minAge: 0, maxAge: 0, seed: 1, now: $now);
    $pesel = Pesel::fake(sex: Sex::Male, minAge: 0, maxAge: 0, seed: 1, now: $now);

    expect($cnp->getBirthDate()->format('Y-m-d'))->toBe('1800-01-01')
        ->and($pesel->getBirthDate()->format('Y-m-d'))->toBe('1800-01-01');
});

it('keeps the first carried date when its next birthday falls later in the reference year', function (): void {
    $utc = new DateTimeZone('UTC');
    $now = new DateTimeImmutable('2026-01-01', $utc);
    $from = new DateTimeImmutable('2000-06-01', $utc);
    $window = Fake::carriedAgeWindow($now, 25, 25, $from, $now, static fn (DateTimeImmutable $date): bool => true);

    expect($window)->toEqual([$from, new DateTimeImmutable('2001-01-01', $utc)]);
});
