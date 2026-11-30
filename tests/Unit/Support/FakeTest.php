<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Support\Fake;
use Stdnum\Support\Random;

function fakeNow(string $iso = '2026-06-15'): DateTimeImmutable
{
    return new DateTimeImmutable($iso, new DateTimeZone('UTC'));
}

it('rng(seed) produces a real seeded mulberry32 stream', function (): void {
    // Seed 42's first int in [0,99] is the pinned mulberry32 vector (60).
    expect(Fake::rng(42)->nextInt(0, 99))->toBe(60)
        ->and(Fake::rng(42)->nextInt(0, 99))->toBe(60); // reproducible for the same seed
});

it('rng(null) still yields a usable PRNG', function (): void {
    $value = Fake::rng(null)->nextFloat();

    expect($value)->toBeGreaterThanOrEqual(0.0)->toBeLessThan(1.0);
});

it('today(now) pins the given moment to midnight UTC', function (): void {
    $now = new DateTimeImmutable('2026-06-15 13:45:30', new DateTimeZone('Europe/Bucharest'));

    expect(Fake::today($now)->format('Y-m-d H:i:s'))->toBe('2026-06-15 00:00:00')
        ->and(Fake::today($now)->getTimezone()->getName())->toBe('UTC');
});

it('today(null) is the current day at midnight UTC', function (): void {
    $today = Fake::today(null);

    expect($today->format('H:i:s'))->toBe('00:00:00')
        ->and($today->getTimezone()->getName())->toBe('UTC')
        ->and($today->format('Y-m-d'))->toBe((new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d'));
});

it('toUtcMidnight keeps the calendar date and strips only the time-of-day', function (): void {
    // UTC input: only the time-of-day is discarded, the date is untouched.
    $utc = new DateTimeImmutable('1988-07-15 23:59:59', new DateTimeZone('UTC'));
    expect(Fake::toUtcMidnight($utc)->format('Y-m-d H:i:s'))->toBe('1988-07-15 00:00:00')
        ->and(Fake::toUtcMidnight($utc)->getTimezone()->getName())->toBe('UTC');

    // A non-UTC input keeps ITS OWN calendar date. This test previously
    // asserted the opposite ('1988-07-16'), ratifying convert-before-truncate --
    // which made the faker encode the day before the one the caller requested.
    $ny = new DateTimeImmutable('1988-07-15 23:59:59', new DateTimeZone('America/New_York'));
    expect(Fake::toUtcMidnight($ny)->format('Y-m-d H:i:s'))->toBe('1988-07-15 00:00:00');

    $eastOfUtc = new DateTimeImmutable('1988-07-15 00:00:00', new DateTimeZone('+03:00'));
    expect(Fake::toUtcMidnight($eastOfUtc)->format('Y-m-d'))->toBe('1988-07-15');

    $farWest = new DateTimeImmutable('1988-07-15 00:00:00', new DateTimeZone('-11:00'));
    expect(Fake::toUtcMidnight($farWest)->format('Y-m-d'))->toBe('1988-07-15');
});

it('toUtcMidnight pins the first and the last day PHP reads back and refuses the days outside them', function (): void {
    // setDate() reaches years a string cannot; the zone is dropped as for any date.
    $day = static fn (int $y, int $m, int $d): DateTimeImmutable => (new DateTimeImmutable('2026-06-15 13:45:00', new DateTimeZone('+05:00')))->setDate($y, $m, $d);

    foreach ([
        '-292277022657-01-28' => $day(-292277022657, 1, 28),
        '2026-06-15' => $day(2026, 6, 15),
        '9999-12-31' => $day(9999, 12, 31),
    ] as $expected => $input) {
        try {
            $pinned = Fake::toUtcMidnight($input);
        } catch (InvalidArgumentException $error) {
            $this->fail('A supported civil date was rejected: '.$error->getMessage());
        }

        expect($pinned->format('Y-m-d H:i:s e'))->toBe($expected.' 00:00:00 UTC');
    }

    expect(fn () => Fake::toUtcMidnight($day(-292277022657, 1, 27)))
        ->toThrow(InvalidArgumentException::class, 'Faker cannot use the date -292277022657-01-27: PHP reads the dates it writes back as the same day only from -292277022657-01-28 to 9999-12-31.')
        ->and(fn () => Fake::toUtcMidnight($day(10000, 1, 1)))
        ->toThrow(InvalidArgumentException::class, 'Faker cannot use the date 10000-01-01:')
        ->and(fn () => Fake::today($day(10000, 1, 1)))
        ->toThrow(InvalidArgumentException::class, 'Faker cannot use the date 10000-01-01:')
        ->and(fn () => Fake::explicitBirthDate($day(-292277022657, 1, 27), fakeNow(), 'X'))
        ->toThrow(InvalidArgumentException::class, 'Faker cannot use the date -292277022657-01-27:');
});

it('takes the bound of toUtcMidnight from PHP: the first and the last day it writes and reads back as themselves', function (): void {
    $utc = new DateTimeZone('UTC');
    $readBack = static function (string $written) use ($utc): ?string {
        try {
            return (new DateTimeImmutable($written.' 00:00:00', $utc))->format('Y-m-d');
        } catch (Exception) {
            return null;
        }
    };

    // The first day: the first midnight UTC with a 64-bit timestamp. PHP_INT_MIN
    // seconds falls on the day before, which PHP reads back as another date.
    expect((new DateTimeImmutable('@'.PHP_INT_MIN))->format('Y-m-d H:i:s'))->toBe('-292277022657-01-27 08:29:52')
        ->and($readBack('-292277022657-01-28'))->toBe('-292277022657-01-28')
        ->and((new DateTimeImmutable('-292277022657-01-28 00:00:00', $utc))->getTimestamp())->toBe(intdiv(PHP_INT_MIN, 86400) * 86400)
        ->and($readBack('-292277022657-01-27'))->not->toBeIn([null, '-292277022657-01-27'])
        // The last day: Y writes the next year with five digits and no sign, which
        // PHP's parser refuses (it reads some such years as another date).
        ->and($readBack('9999-12-31'))->toBe('9999-12-31')
        ->and((new DateTimeImmutable('9999-12-31', $utc))->setDate(10000, 1, 1)->format('Y-m-d'))->toBe('10000-01-01')
        ->and($readBack('10000-01-01'))->toBeNull()
        ->and($readBack('99999-06-15'))->toBe('2009-06-15');
});

it('resolveAgeRange defaults an open range to [0, 100]', function (): void {
    expect(Fake::resolveAgeRange(null, null))->toBe([0, 100])
        ->and(Fake::resolveAgeRange(25, 30))->toBe([25, 30])
        ->and(Fake::resolveAgeRange(40, null))->toBe([40, 100]);
});

it('resolveAgeRange rejects a nonsensical window with the documented message', function (int $min, int $max): void {
    expect(fn () => Fake::resolveAgeRange($min, $max))
        ->toThrow(InvalidArgumentException::class, 'Faker received invalid age range');
})->with([
    'negative min' => [-1, 10],
    'negative max' => [10, -1],
    'min above max' => [30, 20],
]);

it('birthDateInAgeRange is deterministic and lands at midnight UTC', function (): void {
    $date = Fake::birthDateInAgeRange(new Random(42), fakeNow(), 0, 100);

    expect($date->format('Y-m-d H:i:s'))->toBe('1986-03-02 00:00:00')
        ->and($date->getTimezone()->getName())->toBe('UTC')
        ->and(Fake::birthDateInAgeRange(new Random(42), fakeNow(), 0, 100)->format('Y-m-d'))->toBe('1986-03-02');
});

it('birthDateInAgeRange keeps the age within the requested window', function (int $seed): void {
    $now = fakeNow();
    $date = Fake::birthDateInAgeRange(new Random($seed), $now, 20, 30);
    $age = $date->diff($now)->y;

    expect($date <= $now)->toBeTrue()
        ->and($age)->toBeGreaterThanOrEqual(20)->toBeLessThanOrEqual(30);
})->with(range(1, 25));

it('does not leak the age bound on a leap-day now', function (): void {
    // On 2024-02-29 with minAge=maxAge=18 the window is exactly
    // [2005-03-01 .. 2006-02-28]: someone born 2006-02-28 has turned 18, someone
    // born 2006-03-01 has not. The old code did `-18 years` on Feb 29, which PHP
    // overflows to 2006-03-01, admitting a 17-year-old.
    $leapNow = new DateTimeImmutable('2024-02-29', new DateTimeZone('UTC'));
    $latest = new DateTimeImmutable('2006-02-28', new DateTimeZone('UTC'));
    $earliest = new DateTimeImmutable('2005-03-01', new DateTimeZone('UTC'));

    // This seed probes the upper boundary when the reference day is February 29.
    $probe = Fake::birthDateInAgeRange(new Random(471), $leapNow, 18, 18);
    expect($probe >= $earliest && $probe <= $latest)->toBeTrue();

    foreach (range(1, 60) as $seed) {
        $date = Fake::birthDateInAgeRange(new Random($seed), $leapNow, 18, 18);
        expect($date >= $earliest && $date <= $latest)->toBeTrue();
    }
});

/*
 * The carried draw (Deterministic generation and time): a birth date the identifier can carry, for every seed
 * of a request some seed can satisfy, with the old single draw kept wherever it worked.
 */

/** @return Closure(DateTimeImmutable): bool carries every date on or after $first */
function carriesFrom(string $first): Closure
{
    $bound = fakeNow($first);

    return static fn (DateTimeImmutable $date): bool => $date >= $bound;
}

it('explicitBirthDate keeps the civil date the caller wrote and refuses one after now', function (): void {
    $now = fakeNow();
    $past = new DateTimeImmutable('1988-07-15 00:00:00', new DateTimeZone('+03:00'));
    try {
        $civilBirth = Fake::explicitBirthDate($past, $now, 'X');
        $bornToday = Fake::explicitBirthDate($now, $now, 'X');
    } catch (InvalidArgumentException $error) {
        $this->fail('A birth date on or before the reference day was rejected: '.$error->getMessage());
    }

    expect($civilBirth->format('Y-m-d H:i:s e'))
        ->toBe('1988-07-15 00:00:00 UTC')
        ->and($bornToday)->toEqual($now)
        ->and(fn () => Fake::explicitBirthDate($now->modify('+1 day'), $now, 'X'))
        ->toThrow(InvalidArgumentException::class, 'Faker cannot produce a X for future birth date 2026-06-16 (now=2026-06-15)');
});

it('carriedAgeWindow is the age window clipped to the dates the identifier can carry', function (): void {
    $now = fakeNow();
    $always = static fn (DateTimeImmutable $date): bool => true;
    $from = fakeNow('1800-01-01');

    $days = static fn (?array $dates): ?array => $dates === null
        ? null
        : array_map(static fn (DateTimeImmutable $day): string => $day->format('Y-m-d'), $dates);
    $window = static fn (int $min, int $max, string $until, Closure $carries): ?array => $days(Fake::carriedAgeWindow($now, $min, $max, $from, fakeNow($until), $carries));

    expect($window(0, 100, '2099-12-31', $always))->toBe(['1925-06-16', '2026-06-15'])      // the window birthDateInAgeRange draws from
        ->and($window(0, 100, '1979-08-03', $always))->toBe(['1925-06-16', '1979-08-03'])
        ->and($window(0, PHP_INT_MAX, '2099-12-31', $always))->toBe(['1800-01-01', '2026-06-15']) // clipped, never computed
        ->and($window(227, 300, '2099-12-31', $always))->toBeNull()                       // every admitted birth is before 1800
        ->and($window(PHP_INT_MAX, PHP_INT_MAX, '2099-12-31', $always))->toBeNull()
        ->and($window(0, 100, '2099-12-31', carriesFrom('2026-06-16')))->toBeNull()     // its last day is not carried
        ->and($window(0, 100, '2099-12-31', carriesFrom('2026-06-15')))->toBe(['1925-06-16', '2026-06-15'])
        // A window that overlaps the carried range on a single day is that day.
        ->and($days(Fake::carriedAgeWindow(fakeNow('1800-01-01'), 0, 100, $from, fakeNow('2299-12-31'), $always)))->toBe(['1800-01-01', '1800-01-01']);
});

it('refuses invalid ages before deriving a carried window', function (int $min, int $max): void {
    $from = fakeNow('1800-01-01');
    $until = fakeNow('2299-12-31');
    $carries = static fn (DateTimeImmutable $day): bool => true;

    expect(fn () => Fake::carriedAgeWindow(fakeNow(), $min, $max, $from, $until, $carries))
        ->toThrow(InvalidArgumentException::class, 'Faker received invalid age range');
})->with([
    'negative years would produce future births' => [-1, -1],
    'subtracting the minimum integer would overflow the year' => [PHP_INT_MIN, 0],
    'inverted ages are invalid even inside both encoding bounds' => [1, 0],
]);

it('uses the written civil dates of the reference and both carrier bounds', function (): void {
    $now = new DateTimeImmutable('2026-06-15 00:00:00+14:00');
    $from = new DateTimeImmutable('2026-06-15 13:00:00-11:00');
    $until = new DateTimeImmutable('2026-06-15 23:00:00+09:00');
    $carries = static fn (DateTimeImmutable $day): bool => $day->format('Y-m-d H:i:s e') === '2026-06-15 00:00:00 UTC';
    $window = Fake::carriedAgeWindow($now, 0, PHP_INT_MAX, $from, $until, $carries);
    if ($window === null) {
        $this->fail('All three civil dates identify the same encodable day.');
    }

    $expected = fakeNow('2026-06-15');
    expect($window)->toEqual([$expected, $expected])
        ->and(Fake::carriedBirthDateInAgeRange(new Random(42), $now, 0, PHP_INT_MAX, $window, $carries))->toEqual($expected);
});

it('refuses carrier dates outside the calendar supported by its arithmetic', function (): void {
    $now = fakeNow();
    $from = fakeNow('1800-01-01');
    $until = fakeNow('2299-12-31');
    $carries = static fn (DateTimeImmutable $day): bool => true;
    $tooEarly = $from->setDate(PHP_INT_MIN, 1, 1);
    $tooLate = $until->setDate(10000, 1, 1);

    expect(fn () => Fake::carriedAgeWindow($now, 0, PHP_INT_MAX, $tooEarly, $until, $carries))
        ->toThrow(InvalidArgumentException::class, 'Faker cannot use the date')
        ->and(fn () => Fake::carriedAgeWindow($now, 0, PHP_INT_MAX, $from, $tooLate, $carries))
        ->toThrow(InvalidArgumentException::class, 'Faker cannot use the date');
});

it('carriedBirthDateInAgeRange keeps a first draw that lands on either end of the window', function (): void {
    // These seeds draw offset 0 and the last offset of any window under 200,000 days
    // (see FakeAgeBoundaryTest), so both ends of the window are a first draw.
    $now = fakeNow();
    $always = static fn (DateTimeImmutable $date): bool => true;
    $window = Fake::carriedAgeWindow($now, 0, 100, fakeNow('1800-01-01'), fakeNow('2099-12-31'), $always);
    assert($window !== null);

    foreach ([879806 => '1925-06-16', 226882 => '2026-06-15'] as $seed => $day) {
        expect(Fake::carriedBirthDateInAgeRange(new Random($seed), $now, 0, 100, $window, $always)->format('Y-m-d'))->toBe($day)
            ->and(Fake::birthDateInAgeRange(new Random($seed), $now, 0, 100)->format('Y-m-d'))->toBe($day);
    }
});

it('carriedBirthDateInAgeRange reaches every day of a carried part, and no other day', function (): void {
    // Only the last three days of the [0, 100] window are carried, so nearly every
    // first draw misses and the second draw must find the run's first day and reach
    // its last.
    $now = fakeNow();
    $carries = carriesFrom('2026-06-13');
    $window = Fake::carriedAgeWindow($now, 0, 100, fakeNow('1800-01-01'), fakeNow('2099-12-31'), $carries);
    assert($window !== null);

    $days = [];
    for ($seed = 0; $seed < 60; $seed++) {
        $days[Fake::carriedBirthDateInAgeRange(new Random($seed), $now, 0, 100, $window, $carries)->format('Y-m-d H:i:s')] = true;
    }
    ksort($days);

    expect(array_keys($days))->toBe(['2026-06-13 00:00:00', '2026-06-14 00:00:00', '2026-06-15 00:00:00']);
});

it('draws within the encoding window when the identifier carries every day inside it', function (): void {
    $from = fakeNow('2026-06-14');
    $now = fakeNow('2026-06-15');
    $carries = static fn (DateTimeImmutable $day): bool => true;
    $window = Fake::carriedAgeWindow($now, 0, 100, $from, $now, $carries);
    if ($window === null) {
        $this->fail('Both days are encodable.');
    }

    // The first draw misses the encoding; seed 42's second fraction picks its first day.
    expect(Fake::carriedBirthDateInAgeRange(new Random(42), $now, 0, 100, $window, $carries))->toEqual($from);
});

it('carriedBirthDateInAgeRange keeps the old single draw, and its one PRNG step, whenever that date is carried', function (): void {
    $now = fakeNow();
    $carries = carriesFrom('1950-01-01');
    $window = Fake::carriedAgeWindow($now, 0, 100, fakeNow('1800-01-01'), fakeNow('2099-12-31'), $carries);
    assert($window !== null);

    $kept = 0;
    foreach (range(0, 199) as $seed) {
        $reference = new Random($seed);
        $old = Fake::birthDateInAgeRange($reference, $now, 0, 100);
        if (! $carries($old)) {
            continue;
        }
        $rng = new Random($seed);
        expect(Fake::carriedBirthDateInAgeRange($rng, $now, 0, 100, $window, $carries))->toEqual($old)
            ->and($rng->nextFloat())->toBe($reference->nextFloat());
        $kept++;
    }

    expect($kept)->toBeGreaterThan(100);
});

it('carriedBirthDateInAgeRange draws uniformly over the carried part of the window when the old draw is not carried', function (): void {
    // Carried: 2000-01-01..2026-06-15, a quarter of the [0, 100] window, so most first
    // draws miss and the second draw decides. A fallback that clamped to the first
    // carried day, or drew over the whole window again, would crowd the first half.
    $now = fakeNow();
    $carries = carriesFrom('2000-01-01');
    $window = Fake::carriedAgeWindow($now, 0, 100, fakeNow('1800-01-01'), fakeNow('2099-12-31'), $carries);
    assert($window !== null);
    $middle = fakeNow('2013-03-24'); // halfway between 2000-01-01 and 2026-06-15

    $early = 0;
    $outside = 0;
    for ($seed = 0; $seed < 4000; $seed++) {
        $date = Fake::carriedBirthDateInAgeRange(new Random($seed), $now, 0, 100, $window, $carries);
        $outside += $date < fakeNow('2000-01-01') || $date > $now ? 1 : 0;
        $early += $date < $middle ? 1 : 0;
    }

    // Uniform: 2000 expected in each half; 150 is about 4.7 standard deviations.
    expect($outside)->toBe(0)
        ->and($early)->toBeGreaterThan(1850)->toBeLessThan(2150);
});

it('birthDateInAgeRange refuses an age window with no 64-bit timestamp form with InvalidArgumentException', function (): void {
    expect(fn () => Fake::birthDateInAgeRange(new Random(1), fakeNow(), 0, PHP_INT_MAX))
        ->toThrow(InvalidArgumentException::class, 'it has no 64-bit timestamp form');
});

it('refuses a partially representable raw age window before consuming a draw', function (string $reference, int $min, int $max): void {
    $now = new DateTimeImmutable($reference, new DateTimeZone('UTC'));
    $rng = new Random(42);

    expect(fn () => Fake::birthDateInAgeRange($rng, $now, $min, $max))
        ->toThrow(InvalidArgumentException::class, 'it has no 64-bit timestamp form')
        ->and($rng->nextFloat())->toBe((new Random(42))->nextFloat());
})->with([
    'formerly collapsed to one instant' => ['2026-06-15', 30, 35197752967722426],
    'wrapped into a span of PHP_INT_MAX seconds' => ['2026-06-15 Europe/Dublin', 0, 265032421776328647],
    'oldest endpoint outside the timestamp domain' => ['2026-06-15', 292277024683, 292277024683],
    'one representable day of a partial age window' => ['2026-01-28', 292277024683, 292277024683],
]);

it('draws over representable UTC endpoints whose distance in seconds exceeds PHP_INT_MAX', function (): void {
    $now = fakeNow('2026-01-27');
    $floor = fakeNow('-292277022657-01-28');
    $expected = fakeNow('-51773375878-05-05');
    $carries = static fn (DateTimeImmutable $day): bool => true;
    $window = Fake::carriedAgeWindow($now, 0, PHP_INT_MAX, $floor, $now, $carries);
    if ($window === null) {
        $this->fail('Both endpoints are representable UTC midnights.');
    }

    // Epoch days -106751991167300..20480, with seed 42 selecting -18909837958524.
    expect(Fake::birthDateInAgeRange(new Random(42), $now, 0, 292277024682))->toEqual($expected)
        ->and(Fake::carriedBirthDateInAgeRange(new Random(42), $now, 0, PHP_INT_MAX, $window, $carries))->toEqual($expected);
});

it('resolveAgeRange accepts a window of exactly age 0', function (): void {
    try {
        $range = Fake::resolveAgeRange(0, 0);
    } catch (InvalidArgumentException $error) {
        $this->fail('Age zero is a valid one-age window: '.$error->getMessage());
    }

    expect($range)->toBe([0, 0]);
});

it('carriedAgeWindow clips at the floor it is given, wherever that floor lies', function (): void {
    // A floor before year 1: the window starts at the age window's own first day, not at the floor.
    $window = Fake::carriedAgeWindow(fakeNow(), 0, 2050, fakeNow('-0100-01-01'), fakeNow('2099-12-31'), static fn (DateTimeImmutable $date): bool => true);

    expect($window)->toEqual([fakeNow('-0025-06-16'), fakeNow('2026-06-15')]);
});

it('clips at the first supported day when the maximum age reaches its year exactly', function (): void {
    $from = fakeNow('-292277022657-01-28');
    $now = fakeNow('2026-06-15');
    $oldestAge = 2026 - (-292277022657);

    $window = Fake::carriedAgeWindow($now, 0, $oldestAge, $from, $now, static fn (DateTimeImmutable $day): bool => true);

    expect($window)->toEqual([$from, $now]);
});

it('carriedBirthDateInAgeRange finds a carried part of one day at the end of the window', function (): void {
    $now = fakeNow();
    $carries = static fn (DateTimeImmutable $day): bool => $day == $now;

    foreach ([
        ['1800-01-01', 100, range(0, 29)],
        ['1488-03-02', PHP_INT_MAX, [0]], // The fallback spans exactly 196605 days.
    ] as [$from, $oldestAge, $seeds]) {
        $window = Fake::carriedAgeWindow($now, 0, $oldestAge, fakeNow($from), $now, $carries);
        if ($window === null) {
            $this->fail('The window carries its last day.');
        }

        foreach ($seeds as $seed) {
            try {
                $draw = Fake::carriedBirthDateInAgeRange(new Random($seed), $now, 0, $oldestAge, $window, $carries);
            } catch (InvalidArgumentException $error) {
                $this->fail('A date is available: '.$error->getMessage());
            }

            expect($draw)->toEqual($now);
        }
    }
});

it('draws the only carried day when a fallback window lies before the Unix epoch', function (): void {
    $day = fakeNow('1488-03-02');
    $carries = static fn (DateTimeImmutable $date): bool => true;
    $window = Fake::carriedAgeWindow($day, 0, PHP_INT_MAX, $day, $day, $carries);
    if ($window === null) {
        $this->fail('The carrier includes its single day.');
    }

    $draw = Fake::carriedBirthDateInAgeRange(new Random(42), $day, 0, PHP_INT_MAX, $window, $carries);
    expect($draw->format('Y-m-d H:i:s e'))->toBe('1488-03-02 00:00:00 UTC');
});
