<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Faker;

use DateTimeImmutable;
use Error;
use InvalidArgumentException;
use Stdnum\AT\Vnr;
use Stdnum\Contract\Fakeable;
use TypeError;

/*
 * Source-first: Dachverband, Was ist die Versicherungsnummer?, sections
 * Laufnummer/Pruefziffer/Nicht nur Geburtsdaten. Fourth-position control,
 * serial100..999, DDMMYY, products3,7,9,5,8,4,2,1,6 mod11; residue10 unused.
 * https://www.sozialversicherung.gv.at/cdscontent/?contentid=10007.820902
 * All vectors below are synthetic, calculated without the implementation.
 */
function atVnrSpecControl(string $serial, string $date): int
{
    return (3 * (int) $serial[0] + 7 * (int) $serial[1] + 9 * (int) $serial[2]
        + 5 * (int) $date[0] + 8 * (int) $date[1] + 4 * (int) $date[2]
        + 2 * (int) $date[3] + (int) $date[4] + 6 * (int) $date[5]) % 11;
}

function atVnrSpecFormation(string $value, ?string $date = null): bool
{
    return preg_match('/^[1-9][0-9]{9}$/D', $value) === 1
        && atVnrSpecControl(substr($value, 0, 3), substr($value, 4)) === (int) $value[3]
        && ($date === null || substr($value, 4) === $date);
}

it('anchors independent Austrian fourth-position arithmetic and exceptional residue', function (): void {
    //100 +010100 =>3+8+2=13;999 +311299 =>27+63+81+15+8+4+4+9+54=265.
    expect(atVnrSpecControl('100', '010100'))->toBe(2)
        ->and(atVnrSpecControl('999', '311299'))->toBe(1)
        ->and(atVnrSpecControl('102', '010100'))->toBe(9)
        ->and(atVnrSpecControl('107', '010100'))->toBe(10)
        ->and(atVnrSpecFormation('1002010100'))->toBeTrue()
        ->and(atVnrSpecFormation('9991311299'))->toBeTrue();
});

it('declares Austrian complete-date input without claiming an encoded century or sex', function (): void {
    expect(is_subclass_of(Vnr::class, Fakeable::class))->toBeTrue()
        ->and(array_map(static fn ($p): string => $p->getName(), (new \ReflectionMethod(Vnr::class, 'fake'))->getParameters()))->toBe(['birthDate', 'seed', 'now'])
        ->and(atVnrSpecFormation((string) Vnr::fake()))->toBeTrue();
});

it('independently verifies 2000 Austrian seeds and ordinary date fields', function (): void {
    $failures = $checks = $firstDigits = [];
    $now = new DateTimeImmutable('2099-12-31');
    for ($seed = 0; $seed < 2000; $seed++) {
        try {
            $number = Vnr::fake(seed: $seed, now: $now);
            $value = $number->value();
            $checks[$value[3]] = true;
            $firstDigits[$value[0]] = true;
            if (! atVnrSpecFormation($value)
                || ! checkdate((int) substr($value, 6, 2), (int) substr($value, 4, 2), 2000 + (int) substr($value, 8, 2))
                || Vnr::fake(seed: $seed, now: $now)->value() !== $value
                || Vnr::parse($value)->value() !== $value
                || $number->compact() !== $value || $number->jsonSerialize() !== $value || (string) $number !== $value) {
                $failures[] = $seed;
            }
        } catch (\Throwable $error) {
            $failures[] = [$seed, $error::class];
        }
    }
    expect($failures)->toBe([])->and($checks)->toHaveCount(10)->and($firstDigits)->toHaveCount(9);
});

it('keeps exact Austrian civil dates through century and leap seams', function (string $date): void {
    $now = new DateTimeImmutable('2099-12-31');
    foreach ([0, 42, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $birth = new DateTimeImmutable($date.' 00:15:00 +14:00');
        $value = Vnr::fake(birthDate: $birth, seed: $seed, now: $now)->value();
        expect(atVnrSpecFormation($value, $birth->format('dmy')))->toBeTrue()
            ->and(Vnr::fake($birth, $seed, $now)->value())->toBe($value);
    }
})->with(['1800-01-01', '1899-12-31', '1900-01-01', '1900-02-28', '1904-02-29', '1999-12-31', '2000-01-01', '2000-02-29', '2099-12-31']);

it('clips Austrian default dates at the first supported day and at now', function (): void {
    foreach (range(0, 199) as $seed) {
        $day = new DateTimeImmutable('1800-01-01');
        expect(substr(Vnr::fake(seed: $seed, now: $day)->value(), 4))->toBe('010100');
        $mid = new DateTimeImmutable('1800-01-02');
        expect(substr(Vnr::fake(seed: $seed, now: $mid)->value(), 4))->toBeIn(['010100', '020100']);
    }
    foreach (range(0, 49) as $seed) {
        expect(Vnr::fake(seed: $seed, now: new DateTimeImmutable('2099-12-31'))->value())
            ->toBe(Vnr::fake(seed: $seed, now: new DateTimeImmutable('2150-12-31'))->value());
    }
});

it('reaches both ordinary Austrian serial endpoints with decimal fourth-position controls', function (): void {
    // Independent mulberry32 arithmetic chooses first-two-digit groups10/99 and
    // first/last usable candidates for DDMMYY290200; controls are computed above.
    $birth = new DateTimeImmutable('2000-02-29');
    $now = new DateTimeImmutable('2026-06-15');
    foreach ([[910, '1001290200'], [104, '9994290200']] as [$seed, $expected]) {
        expect(Vnr::fake(birthDate: $birth, seed: $seed, now: $now)->value())->toBe($expected)
            ->and(atVnrSpecFormation($expected, '290200'))->toBeTrue();
    }
});

it('refuses impossible Austrian dates and strict options before any draw', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    $range = new InvalidArgumentException('Versicherungsnummer Faker takes ordinary dates from 1800-01-01 to 2099-12-31.');
    $cases = [
        [static fn (?int $seed) => Vnr::fake(birthDate: new DateTimeImmutable('1799-12-31'), seed: $seed, now: $now), $range],
        [static fn (?int $seed) => Vnr::fake(birthDate: new DateTimeImmutable('2100-01-01'), seed: $seed, now: new DateTimeImmutable('2150-01-01')), $range],
        [static fn (?int $seed) => Vnr::fake(birthDate: $now->modify('+1 day'), seed: $seed, now: $now), InvalidArgumentException::class],
        [static fn (?int $seed) => Vnr::fake(seed: $seed, now: new DateTimeImmutable('1799-12-31')), InvalidArgumentException::class],
        [static fn (?int $seed) => Vnr::fake(seed: $seed, now: $now->setDate(10000, 1, 1)), InvalidArgumentException::class],
        [static fn (?int $seed) => Vnr::fake(birthDate: '2000-01-01', seed: $seed), TypeError::class],
        [static fn (?int $seed) => Vnr::fake(seed: '42'), TypeError::class],
        [static fn (?int $seed) => Vnr::fake(now: '2026-06-15', seed: $seed), TypeError::class],
        [static fn (?int $seed) => Vnr::fake(sex: 'male', seed: $seed), Error::class],
        [static fn (?int $seed) => Vnr::fake(serial: 100, seed: $seed), Error::class],
        [static fn (?int $seed) => Vnr::fake(administrative: true, seed: $seed), Error::class],
    ];
    foreach ($cases as [$call, $error]) {
        foreach ([null, 0, -1, 42] as $seed) {
            mt_srand(2345);
            $next = mt_rand();
            mt_srand(2345);
            try {
                expect(static fn () => $call($seed))->toThrow($error)->and(mt_rand())->toBe($next);
            } finally {
                mt_srand();
            }
        }
    }
});

it('isolates Austrian seeded generation from the global RNG and normalizes uint32 seeds', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    mt_srand(5678);
    $next = mt_rand();
    mt_srand(5678);
    try {
        $number = Vnr::fake(seed: 42, now: $now);
        expect(mt_rand())->toBe($next)->and($number->value())->toBe(Vnr::fake(seed: 4_294_967_338, now: $now)->value())
            ->and(Vnr::fake(seed: -1, now: $now)->value())->toBe(Vnr::fake(seed: 4_294_967_295, now: $now)->value());
    } finally {
        mt_srand();
    }
});
