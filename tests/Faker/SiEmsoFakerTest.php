<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Tests\Faker\SiEmso;

use DateTimeImmutable;
use DateTimeZone;
use Error;
use InvalidArgumentException;
use ReflectionMethod;
use Stdnum\Contract\Fakeable;
use Stdnum\SI\Emso;
use Throwable;
use TypeError;

/*
 * Spec-first ordinary register50 generation: Uredba OIŠ1999 arts2-4, current
 * NPB1 from27May2024; ZCRP art8 currentNPB4; Ministry EVA2023-1711-0026 p2
 * explicitly describes the last3 year digits. Year domain1900..2099 is a narrow
 * generation policy, not an assertion that the parser's broader century split
 * is authoritatively sourced. Every literal below except the marked published
 * fictional example is independently constructed from the printed equations.
 */

/** Independently invert only the generation centuries and test weighted total including control. */
function hasFormation(string $value, DateTimeImmutable $now, ?string $date = null, ?string $sex = null): bool
{
    if (preg_match('/^[0-9]{13}$/D', $value) !== 1 || substr($value, 7, 2) !== '50') {
        return false;
    }
    $yyy = (int) substr($value, 4, 3);
    if ($yyy >= 900) {
        $year = 1000 + $yyy;
    } elseif ($yyy <= 99) {
        $year = 2000 + $yyy;
    } else {
        return false;
    }
    $day = (int) substr($value, 0, 2);
    $month = (int) substr($value, 2, 2);
    $civil = sprintf('%04d-%02d-%02d', $year, $month, $day);
    $serial = (int) substr($value, 9, 3);
    if (! checkdate($month, $day, $year) || $civil > $now->format('Y-m-d')
        || ($date !== null && $civil !== $date)
        || ($sex !== null && ($serial < 500 ? 'male' : 'female') !== $sex)) {
        return false;
    }
    $total = (int) $value[12];
    for ($position = 0; $position < 12; $position++) {
        $total += (int) $value[$position] * (7 - $position % 6);
    }

    return $total % 11 === 0;
}

it('anchors SI forward birth-year fields sex bands and independent mod11 vectors', function (string $value, string $date, string $sex): void {
    $now = new DateTimeImmutable('2150-06-15');
    expect(hasFormation($value, $now, $date, $sex))->toBeTrue()
        ->and(Emso::check($value, now: $now))->toBeNull();
})->with([
    ['0101900500018', '1900-01-01', 'male'],
    ['0101900509996', '1900-01-01', 'female'],
    // Uredba1999 Priloga1 explicitly labels this example fictional/unallocated.
    ['2902932505526', '1932-02-29', 'female'],
    ['3112999505000', '1999-12-31', 'female'],
    ['2902000500004', '2000-02-29', 'male'],
    ['2902000504999', '2000-02-29', 'male'],
    ['2902000505006', '2000-02-29', 'female'],
    ['2902000509990', '2000-02-29', 'female'],
    ['3112099500011', '2099-12-31', 'male'],
]);

it('exposes SI complete birthDate sex seed and now under Fakeable', function (): void {
    expect(is_subclass_of(Emso::class, Fakeable::class))->toBeTrue();
    $parameters = (new ReflectionMethod(Emso::class, 'fake'))->getParameters();
    expect(array_map(static fn ($parameter): string => $parameter->getName(), $parameters))->toBe(['birthDate', 'sex', 'seed', 'now']);
    foreach ($parameters as $parameter) {
        expect($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull();
    }
    expect(Emso::fake())->toBeInstanceOf(Emso::class);
});

it('independently verifies 2000 SI seeds per default and explicit sex branch', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    $failures = [];
    $sexes = [];
    $checks = [];
    $serials = ['male' => [], 'female' => []];
    foreach ([null, 'male', 'female'] as $sex) {
        for ($seed = 0; $seed < 2000; $seed++) {
            try {
                $date = $sex === null ? null : '2000-02-29';
                $birth = $date === null ? null : new DateTimeImmutable($date);
                $number = Emso::fake(birthDate: $birth, sex: $sex, seed: $seed, now: $now);
                $value = $number->value();
                if (! hasFormation($value, $now, $date, $sex)
                    || Emso::fake(birthDate: $birth, sex: $sex, seed: $seed, now: $now)->value() !== $value
                    || Emso::parse($value, now: $now)->value() !== $value) {
                    $failures[] = [$sex, $seed];
                }
                $encodedSex = (int) substr($value, 9, 3) < 500 ? 'male' : 'female';
                $sexes[$encodedSex] = true;
                $checks[(int) $value[12]] = true;
                if ($sex !== null) {
                    $serials[$sex][(int) substr($value, 9, 3)] = true;
                }
            } catch (Throwable $exception) {
                $failures[] = [$sex, $seed, $exception::class];
            }
            if (count($failures) >= 3) {
                break 2;
            }
        }
    }
    $seenSexes = array_keys($sexes);
    $seenChecks = array_keys($checks);
    sort($seenSexes);
    sort($seenChecks);
    expect($failures)->toBe([])->and($seenSexes)->toBe(['female', 'male'])->and($seenChecks)->toBe(range(0, 9));
    // Independently known available endpoints for29February2000, not a global serial restriction.
    expect(isset($serials['male'][0]))->toBeTrue()->and(isset($serials['male'][499]))->toBeTrue()
        ->and(isset($serials['female'][500]))->toBeTrue()->and(isset($serials['female'][999]))->toBeTrue();
});

it('keeps SI civil date and exact sex across birth-year and leap boundaries', function (string $date): void {
    $now = new DateTimeImmutable('2150-06-15');
    $birth = new DateTimeImmutable($date.' 00:30:00', new DateTimeZone('Pacific/Kiritimati'));
    foreach (['male', 'female'] as $sex) {
        foreach ([0, 42, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
            expect(hasFormation(Emso::fake(birthDate: $birth, sex: $sex, seed: $seed, now: $now)->value(), $now, $date, $sex))->toBeTrue();
        }
    }
})->with(['1900-01-01', '1900-02-28', '1932-02-29', '1999-12-31', '2000-01-01', '2000-02-29', '2099-12-31']);

it('excludes SI remainder1 while retaining remainder0 independently of parser acceptance', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    expect(hasFormation('0101900500000', $now))->toBeFalse()
        ->and(Emso::check('0101900500000', now: $now))->not->toBeNull()
        ->and(hasFormation('3112999505000', $now, '1999-12-31', 'female'))->toBeTrue();
});

it('keeps SI defaults in the finite date domain and on or before the reference day', function (): void {
    foreach (['1900-01-01', '1900-01-02', '2000-01-01', '2024-02-29', '2150-06-15', '9999-12-31'] as $clock) {
        $now = new DateTimeImmutable($clock);
        foreach ([0, 42, 999, -1] as $seed) {
            expect(hasFormation(Emso::fake(seed: $seed, now: $now)->value(), $now))->toBeTrue();
        }
    }
    $now = new DateTimeImmutable('2026-06-15 00:30:00', new DateTimeZone('Pacific/Kiritimati'));
    expect(hasFormation(Emso::fake(birthDate: $now, sex: 'female', seed: 42, now: $now)->value(), $now, '2026-06-15', 'female'))->toBeTrue();
});

it('refuses impossible SI dates selectors and clocks before RNG creation', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    $range = new InvalidArgumentException('EMŠO Faker birthDate must be in 1900-2099 and not after now.');
    foreach ([
        [['birthDate' => new DateTimeImmutable('1899-12-31'), 'now' => $now], $range],
        [['birthDate' => new DateTimeImmutable('2100-01-01'), 'now' => new DateTimeImmutable('2150-06-15')], $range],
        [['birthDate' => $now->modify('+1 day'), 'now' => $now], InvalidArgumentException::class],
        [['birthDate' => $now->setDate(10000, 1, 1), 'now' => $now], InvalidArgumentException::class],
        [['now' => new DateTimeImmutable('1899-12-31')], InvalidArgumentException::class],
        [['now' => $now->setDate(10000, 1, 1)], InvalidArgumentException::class],
        [['now' => $now->setDate(PHP_INT_MIN, 1, 1)], InvalidArgumentException::class],
        [['sex' => 'Female', 'now' => $now], InvalidArgumentException::class],
        [['sex' => '', 'now' => $now], InvalidArgumentException::class],
    ] as [$options, $error]) {
        foreach ([null, 0, 42, -1] as $seed) {
            mt_srand(491);
            $next = mt_rand();
            mt_srand(491);
            try {
                expect(static fn () => Emso::fake(...[...$options, 'seed' => $seed]))->toThrow($error)
                    ->and(mt_rand())->toBe($next);
            } finally {
                mt_srand();
            }
        }
    }
});

it('preserves SI uint32 determinism positional options and seeded global RNG state', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    foreach ([[0, 4294967296], [-1, 4294967295], [42, 4294967338], [PHP_INT_MIN, 0], [PHP_INT_MAX, -1]] as [$left, $right]) {
        expect(Emso::fake(seed: $left, now: $now)->value())->toBe(Emso::fake(seed: $right, now: $now)->value());
    }
    $birth = new DateTimeImmutable('2000-02-29');
    expect(Emso::fake($birth, 'male', 42, $now)->value())->toBe(Emso::fake(birthDate: $birth, sex: 'male', seed: 42, now: $now)->value());
    mt_srand(491);
    $next = mt_rand();
    mt_srand(491);
    try {
        Emso::fake(seed: 42, now: $now);
        expect(mt_rand())->toBe($next);
    } finally {
        mt_srand();
    }
});

it('keeps SI strict types and unimplemented register allocation and serial selectors before draws', function (): void {
    foreach ([
        [static fn () => Emso::fake(register: 51), Error::class],
        [static fn () => Emso::fake(serial: 1), Error::class],
        [static fn () => Emso::fake(sex: 1), TypeError::class],
        [static fn () => Emso::fake(birthDate: '2000-01-01'), TypeError::class],
        [static fn () => Emso::fake(seed: '42'), TypeError::class],
        [static fn () => Emso::fake(now: '2026-06-15'), TypeError::class],
    ] as [$call, $error]) {
        mt_srand(491);
        $next = mt_rand();
        mt_srand(491);
        try {
            expect($call)->toThrow($error)->and(mt_rand())->toBe($next);
        } finally {
            mt_srand();
        }
    }
});

it('preserves the seeded choice of serial sex band when sex is omitted', function (): void {
    $birth = new DateTimeImmutable('2000-02-29');
    foreach ([0 => 'male', 14 => 'male', 42 => 'female'] as $seed => $expectedSex) {
        $value = Emso::fake(birthDate: $birth, seed: $seed, now: $birth)->value();
        expect(hasFormation($value, $birth, '2000-02-29', $expectedSex))->toBeTrue();
    }
});
