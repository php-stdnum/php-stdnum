<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\PL\Pesel\Enum\Sex;
use Stdnum\PL\Pesel\Pesel;
use Stdnum\Tests\PL\Pesel\TestVectors;

function fakerNow(): DateTimeImmutable
{
    return new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
}

it('advertises the Fakeable capability', function (): void {
    expect(new Pesel('55030148659'))->toBeInstanceOf(Fakeable::class);
});

it('fake() always produces a valid PESEL', function (int $seed): void {
    $now = fakerNow();

    expect(Pesel::isValid(Pesel::fake(seed: $seed, now: $now)->value, $now))->toBeTrue();
})->with(range(1, 50));

it('fake() is deterministic for a fixed (seed, now)', function (): void {
    $now = fakerNow();

    expect(Pesel::fake(seed: 42, now: $now)->value)
        ->toBe(Pesel::fake(seed: 42, now: $now)->value);
});

it('fake(seed:42, now:2026-06-15) produces the documented PESEL', function (): void {
    expect(Pesel::fake(seed: 42, now: fakerNow())->value)->toBe(TestVectors::FAKER_SEED_42);
});

it('fake(seed:123, now:2026-06-15) produces the documented PESEL', function (): void {
    expect(Pesel::fake(seed: 123, now: fakerNow())->value)->toBe(TestVectors::FAKER_SEED_123);
});

it('fake() honors sex + age window under a seed (documented vector)', function (): void {
    $now = fakerNow();
    $p = Pesel::fake(sex: Sex::Female, minAge: 25, maxAge: 30, seed: 1, now: $now);

    expect($p->value)->toBe(TestVectors::FAKER_FEMALE_25_30_SEED_1)
        ->and($p->getSex())->toBe(Sex::Female)
        ->and($p->getBirthDate()->diff($now)->y)->toBeGreaterThanOrEqual(25)->toBeLessThanOrEqual(30);
});

it('fake() honors a requested sex', function (): void {
    $now = fakerNow();

    for ($s = 1; $s <= 20; $s++) {
        expect(Pesel::fake(sex: Sex::Female, seed: $s, now: $now)->getSex())->toBe(Sex::Female)
            ->and(Pesel::fake(sex: Sex::Male, seed: $s, now: $now)->getSex())->toBe(Sex::Male);
    }
});

it('fake() honors an age range', function (): void {
    $now = fakerNow();

    for ($s = 1; $s <= 30; $s++) {
        $age = Pesel::fake(minAge: 20, maxAge: 30, seed: $s, now: $now)->getBirthDate()->diff($now)->y;
        expect($age)->toBeGreaterThanOrEqual(20)->toBeLessThanOrEqual(30);
    }
});

it('fake() never generates a future birth date (future-birth-date rule by construction)', function (int $seed): void {
    $now = fakerNow();

    expect(Pesel::fake(seed: $seed, now: $now)->getBirthDate() <= $now)->toBeTrue();
})->with(range(1, 50));

it('fake() honors an explicit birth date', function (): void {
    $p = Pesel::fake(birthDate: new DateTimeImmutable('1988-07-15', new DateTimeZone('UTC')), seed: 7, now: fakerNow());

    expect($p->getBirthDate()->format('Y-m-d'))->toBe('1988-07-15');
});

it('unseeded fake() yields a valid PESEL', function (): void {
    expect(Pesel::isValid(Pesel::fake()->value))->toBeTrue();
});

/*
 * The Polish month offsets cover 1800 through 2299. Intersect the requested
 * age window with those years before drawing, and reject an empty intersection.
 */

/** A seeded PESEL for each of $seeds, or the failures. @return array{list<Pesel>, list<string>} */
function peselsOver(Closure $fake, int $seeds): array
{
    $pesels = [];
    $failures = [];
    for ($seed = 0; $seed < $seeds; $seed++) {
        try {
            $pesels[] = $fake($seed);
        } catch (Throwable $e) {
            $failures[] = sprintf('seed %d: %s: %s', $seed, $e::class, $e->getMessage());
        }
    }

    return [$pesels, $failures];
}

it('produces a PESEL for every seed at reference dates near the ends of the 1800-2299 bands', function (string $iso, string $first, string $last): void {
    $now = new DateTimeImmutable($iso, new DateTimeZone('UTC'));

    [$pesels, $failures] = peselsOver(static fn (int $seed): Pesel => Pesel::fake(seed: $seed, now: $now), 200);

    expect($failures)->toBe([])
        ->and(array_filter($pesels, static fn (Pesel $p): bool => $p->getBirthDate()->format('Y-m-d') < $first
            || $p->getBirthDate()->format('Y-m-d') > $last
            || ! Pesel::isValid($p->value, $now)))->toBe([]);
})->with([
    'the 1800s band' => ['1850-06-15', '1800-01-01', '1850-06-15'],
    'past the 2200s band' => ['2350-06-15', '2249-06-16', '2299-12-31'],
]);

it('keeps every PESEL the single-draw faker produced near the ends of the bands (golden master)', function (): void {
    expect(Pesel::fake(seed: 5, now: new DateTimeImmutable('1850-06-15', new DateTimeZone('UTC')))->value)->toBe('27870321969')
        ->and(Pesel::fake(seed: 0, now: new DateTimeImmutable('2350-06-15', new DateTimeZone('UTC')))->value)->toBe('49662822319');
});

it('produces a PESEL for every seed of an age window the old draw could not compute', function (int $maxAge): void {
    [$pesels, $failures] = peselsOver(static fn (int $seed): Pesel => Pesel::fake(maxAge: $maxAge, seed: $seed, now: fakerNow()), 50);

    expect($failures)->toBe([])
        ->and($pesels)->toHaveCount(50);
})->with([
    'maxAge + 1 is not an int' => [PHP_INT_MAX],
    'the timestamp difference overflows' => [292277024682],
    'the timestamps wrap out of order' => [1000000000000000],
]);

it('draws a PESEL birth date across the carried interval when the raw age window overflows', function (): void {
    // The 82,711 dates start on 1800-01-01. The second Mulberry32 words for
    // seeds 0 and 42 select offsets 27 and 37,078 after the sex draw.
    expect(Pesel::fake(maxAge: 584554049318, seed: 0, now: fakerNow())->getBirthDate()->format('Y-m-d'))->toBe('1800-01-28')
        ->and(Pesel::fake(maxAge: 584554049318, seed: 42, now: fakerNow())->getBirthDate()->format('Y-m-d'))->toBe('1901-07-09')
        // On the first day of the 1800s band, the only birth date a PESEL carries is that day.
        ->and(Pesel::fake(maxAge: PHP_INT_MAX, seed: 4, now: new DateTimeImmutable('1800-01-01', new DateTimeZone('UTC')))->getBirthDate()->format('Y-m-d'))
        ->toBe('1800-01-01');
});

it('refuses, with one InvalidArgumentException for every seed, an age window no PESEL can carry', function (string $iso, int $minAge, int $maxAge): void {
    $now = new DateTimeImmutable($iso, new DateTimeZone('UTC'));

    $refusals = [];
    for ($seed = 0; $seed < 25; $seed++) {
        try {
            $refusals[] = 'returned '.Pesel::fake(minAge: $minAge, maxAge: $maxAge, seed: $seed, now: $now)->value;
        } catch (InvalidArgumentException $e) {
            $refusals[] = $e->getMessage();
        }
    }

    expect(array_values(array_unique($refusals)))->toHaveCount(1)
        ->and($refusals[0])->toContain('it carries births from 1800-01-01 to 2299-12-31');
})->with([
    'before the 1800s band' => ['1799-12-31', 0, 100],
    'an age of 584,554,049,289 years: the old window wrapped the timestamp and drew 1990' => ['2026-06-15', 584554049289, 584554049289],
]);

it('reaches both ends of a 500-year carried span when the window is drawn only once', function (int $seed, string $day): void {
    // maxAge PHP_INT_MAX has no 64-bit window, so the only date draw is the one over the
    // carried span, 1800-01-01..2299-12-31 at this reference date. These seeds draw the
    // first and the last offset of any span under 200,000 days.
    $pesel = Pesel::fake(sex: Sex::Female, maxAge: PHP_INT_MAX, seed: $seed, now: new DateTimeImmutable('2299-12-31', new DateTimeZone('UTC')));

    expect($pesel->getBirthDate()->format('Y-m-d'))->toBe($day);
})->with([
    'the first day' => [879806, '1800-01-01'],
    'the last day' => [226882, '2299-12-31'],
]);

it('draws the sex from the seed as the single-draw faker did (golden master)', function (): void {
    // Seed 14's first draw is 0.448: male among two outcomes, which the draw is.
    $pesel = Pesel::fake(seed: 14, now: fakerNow());

    expect($pesel->value)->toBe('68061851038')
        ->and($pesel->getSex())->toBe(Sex::Male);
});
