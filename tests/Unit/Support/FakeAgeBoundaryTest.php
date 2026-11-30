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
 * `Fake::birthDateInAgeRange` must draw a birth date whose CIVIL age at the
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

it('draws both civil-age boundaries across year zero and the Gregorian century cycle', function (int $age, string $first, string $last): void {
    $now = new DateTimeImmutable('2024-02-29', new DateTimeZone('UTC'));
    // The endpoint seeds below select offsets 0 and N-1 for these single-year windows.
    foreach ([879806 => $first, 226882 => $last] as $seed => $expected) {
        $birth = Fake::birthDateInAgeRange(new Random($seed), $now, $age, $age);

        expect($birth->format('Y-m-d'))->toBe($expected)
            ->and(boundaryCivilAge($birth, $now))->toBe($age);
    }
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

it('carries the seeded day from the complete age window into CNP and PESEL', function (int $seed, string $expected): void {
    $now = new DateTimeImmutable('2024-02-29', new DateTimeZone('UTC'));
    // The first Mulberry32 draw selects a day in the inclusive 0000-03-01..2024-02-29 interval.
    $helper = Fake::birthDateInAgeRange(new Random($seed), $now, 0, 2023);
    $cnp = Cnp::fake(gender: Gender::Male, minAge: 0, maxAge: 2023, seed: $seed, now: $now);
    $pesel = Pesel::fake(sex: Sex::Male, minAge: 0, maxAge: 2023, seed: $seed, now: $now);

    expect($helper->format('Y-m-d'))->toBe($expected)
        ->and($cnp->getBirthDate()->format('Y-m-d'))->toBe($expected)
        ->and($pesel->getBirthDate()->format('Y-m-d'))->toBe($expected);
})->with([
    [167, '1895-10-31'],
    [329, '1815-02-01'],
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

it('refuses an age window wholly before the first representable birth date', function (string $reference, int $minAge, int $maxAge): void {
    $now = new DateTimeImmutable($reference, new DateTimeZone('UTC'));
    $rng = new Random(42);

    expect(fn () => Fake::birthDateInAgeRange($rng, $now, $minAge, $maxAge))
        ->toThrow(InvalidArgumentException::class, 'it has no 64-bit timestamp form')
        ->and($rng->nextFloat())->toBe((new Random(42))->nextFloat());
})->with([
    'wrapped but ordered timestamps' => ['2024-03-01', 300000000000, 300000000000],
    'integer ceiling from a modern year' => ['2024-02-29', PHP_INT_MAX - 10, PHP_INT_MAX - 1],
    'integer ceiling from a negative year' => ['-2000-02-29', PHP_INT_MAX - 10, PHP_INT_MAX - 1],
    'one day before the first possible birthday' => ['2026-01-27', 292277024683, 292277024683],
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
        ->and(Fake::carriedAgeWindow($birthday, $age, $age, $first, $birthday, $carries))->toEqual([$first, $first])
        ->and(Fake::birthDateInAgeRange(new Random(879806), $before, $age - 1, $age - 1))->toEqual($first);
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
 * ---- The CLASS: the full (reference date × age window) grid ------------------
 * A single quantified sweep. For every reference date — four Feb-29 dates plus
 * non-leap controls — and every age window, no seed in the swept budget may draw
 * a date outside [minAge, maxAge]. The assertion is SOUND (any out-of-range draw
 * is a real defect); the seed budget only affects how deep the coverage is, never
 * whether a pass is real. Violations are collected and reported per (ref, window)
 * so the RED names the broken maxAge values.
 */
it('every drawn birth date has a civil age within the requested window, on every reference date', function (): void {
    $utc = new DateTimeZone('UTC');
    $refs = [
        // Feb-29 references — where the old boundary is broken.
        '2024-02-29', '2020-02-29', '2016-02-29', '2000-02-29',
        // Non-leap controls, including a leap target year and year seams.
        '2023-02-28', '2025-03-01', '2026-07-23', '2027-01-01', '2025-12-31',
    ];

    $violations = [];

    foreach ($refs as $refIso) {
        $now = new DateTimeImmutable($refIso, $utc);
        $isLeapRef = $now->format('m-d') === '02-29';
        // Feb-29 references get the full N×N age sweep at a generous seed budget
        // (the defect is a single earliest-date-per-cell, so the budget must be
        // deep enough to draw offset 0); the non-leap controls only need a light
        // pass to prove the fix does not over-correct them.
        $seedBudget = $isLeapRef ? 1200 : 200;

        for ($age = 0; $age <= 120; $age++) {
            for ($seed = 0; $seed < $seedBudget; $seed++) {
                $date = Fake::birthDateInAgeRange(new Random($seed), $now, $age, $age);
                $civil = boundaryCivilAge($date, $now);
                if ($civil < $age || $civil > $age) {
                    $violations[] = sprintf(
                        '%s maxAge=%d: drew %s (civil age %d)',
                        $refIso,
                        $age,
                        $date->format('Y-m-d'),
                        $civil,
                    );
                    break; // one witness per cell is enough
                }
            }
        }
    }

    expect($violations)->toBe([], sprintf(
        "%d age windows drew a birth date outside the requested civil-age range:\n%s",
        count($violations),
        implode("\n", array_slice($violations, 0, 40)),
    ));
});

it('wide age windows keep both endpoints in range on a leap-day reference', function (int $min, int $max): void {
    $now = new DateTimeImmutable('2024-02-29', new DateTimeZone('UTC'));

    $violations = [];
    foreach (range(0, 1500) as $seed) {
        $date = Fake::birthDateInAgeRange(new Random($seed), $now, $min, $max);
        $civil = boundaryCivilAge($date, $now);
        if ($civil < $min || $civil > $max) {
            $violations[] = sprintf('seed %d → %s (age %d)', $seed, $date->format('Y-m-d'), $civil);
        }
    }

    expect($violations)->toBe([], sprintf('window [%d, %d] leaked:%s', $min, $max, "\n" . implode("\n", array_slice($violations, 0, 10))));
})->with([
    '[0, 100]'   => [0, 100],
    '[90, 103]'  => [90, 103],
    '[95, 99]'   => [95, 99],
    '[100, 110]' => [100, 110],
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

    expect(Fake::birthDateInAgeRange(new Random(42), $now, 0, 100)->format('Y-m-d'))->toBe('1986-03-02')
        ->and(Cnp::fake(seed: 42, now: $now)->value)->toBe('2700925426704');
});

it('draws both endpoints of every age window inside it, on Feb-29 and ordinary references, including windows wider than 86,399 days', function (): void {
    // Each seed below has an extreme FIRST draw f, and the offset is floor(f * (n + 1)),
    // so the earliest and the latest day of every window are drawn deterministically.
    // The leap predicate, the February clamp and the 86,400-second day divisor in
    // Support\Fake each break this at one endpoint; the divisor only matters past an
    // 86,399-day span, hence the two wide windows.
    $utc = new DateTimeZone('UTC');
    $earliestSeed = 879806; // f < 1/200000: offset 0 of any window under 200,000 days
    $latestSeed = 226882;   // f >= 1 - 1/200000: the last offset of any such window

    expect((new Random($earliestSeed))->nextFloat())->toBeLessThan(1 / 200000)
        ->and((new Random($latestSeed))->nextFloat())->toBeGreaterThanOrEqual(1 - 1 / 200000);

    $windows = array_map(static fn (int $a): array => [$a, $a], range(0, 120));
    $windows[] = [0, 250];
    $windows[] = [0, 300];

    $violations = [];
    foreach (['2024-02-29', '2020-02-29', '2000-02-29', '2026-02-15', '2026-03-29', '2026-06-15', '2025-03-01'] as $ref) {
        $now = new DateTimeImmutable($ref, $utc);
        foreach ($windows as [$min, $max]) {
            foreach ([$earliestSeed, $latestSeed] as $seed) {
                $birth = Fake::birthDateInAgeRange(new Random($seed), $now, $min, $max);
                $civil = boundaryCivilAge($birth, $now);
                if ($civil < $min || $civil > $max) {
                    $violations[] = sprintf('%s window [%d, %d], seed %d: drew %s (civil age %d)', $ref, $min, $max, $seed, $birth->format('Y-m-d'), $civil);
                }
            }
        }
    }

    expect($violations)->toBe([]);
});

it('refuses raw age windows with an invalid age or an unrepresentable endpoint before drawing', function (string $reference, int $minAge, int $maxAge): void {
    $now = new DateTimeImmutable($reference, new DateTimeZone('UTC'));
    $rng = new Random(42);

    expect(fn () => Fake::birthDateInAgeRange($rng, $now, $minAge, $maxAge))
        ->toThrow(InvalidArgumentException::class);
    expect($rng->nextFloat())->toBe((new Random(42))->nextFloat());
})->with([
    'negative minimum would allow a future birth' => ['2026-06-15', -1, 0],
    // The oldest permitted birthday is January 27. The first representable UTC midnight is January 28.
    'exact-age window starts one day before the timestamp floor' => ['2026-01-26', 292_277_024_682, 292_277_024_682],
]);

it('reports the actual reference date when a Faker date request is impossible', function (): void {
    $now = (new CarbonImmutable('2026-06-15 00:00:00', new DateTimeZone('UTC')))
        ->settings(['formatFunction' => 'isoFormat']);
    $rng = new Random(42);
    $tomorrow = new DateTimeImmutable('2026-06-16', new DateTimeZone('UTC'));

    expect(fn () => Fake::birthDateInAgeRange($rng, $now, 0, PHP_INT_MAX))
        ->toThrow(InvalidArgumentException::class, 'at 2026-06-15:')
        ->and(fn () => Fake::explicitBirthDate($tomorrow, $now, 'PESEL'))
        ->toThrow(InvalidArgumentException::class, 'now=2026-06-15')
        ->and($rng->nextFloat())->toBe((new Random(42))->nextFloat());
});

it('refuses an unsupported reference day before drawing a raw age window', function (): void {
    // Midnight UTC on 10000-01-01 has a 64-bit timestamp, outside the supported civil-date range.
    $reference = new DateTimeImmutable('@253402300800');
    $rng = new Random(42);

    expect(fn () => Fake::birthDateInAgeRange($rng, $reference, 0, 0))
        ->toThrow(InvalidArgumentException::class, 'Faker cannot use the date 10000-01-01:')
        ->and($rng->nextFloat())->toBe((new Random(42))->nextFloat());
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

it('refuses an exact age whose youngest birthday predates the timestamp floor without drawing', function (): void {
    $now = new DateTimeImmutable('2026-01-26', new DateTimeZone('UTC'));
    $age = 292_277_024_683;
    $rng = new Random(42);
    // The youngest possible birthday is January 26, two days before the first representable UTC midnight.
    expect(fn () => Fake::birthDateInAgeRange($rng, $now, $age, $age))
        ->toThrow(InvalidArgumentException::class, 'it has no 64-bit timestamp form.')
        ->and($rng->nextFloat())->toBe((new Random(42))->nextFloat());
});
