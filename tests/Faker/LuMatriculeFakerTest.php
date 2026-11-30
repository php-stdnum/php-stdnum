<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Tests\Faker\LuMatricule;

use DateTimeImmutable;
use DateTimeZone;
use Error;
use InvalidArgumentException;
use ReflectionMethod;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Fakeable;
use Stdnum\LU\Matricule;
use Throwable;
use TypeError;

/*
 * Constructed vectors from RGD 28 November 2013 Art.1/3 (personal 13-digit
 * national identifier; Gregorian date + three sequential digits + two controls)
 * and CCSS's "Structure du numéro d'identité (« matricule »)", personal
 * structure2. Both controls cover AAAAMMJJXXX independently.
 * https://data.legilux.public.lu/eli/etat/leg/rgd/2013/11/28/n1/jo/fr/xml
 * https://ccss.public.lu/dam-assets/seculine/ccss-structure-numero-identite-FR.pdf
 * These synthetics were derived before the Faker; none came from a holder.
 */

/** A dihedral-group calculation, independent of production Verhoeff tables. */
function verhoeffValid(string $digits): bool
{
    $permutation = [1, 5, 7, 6, 2, 8, 3, 0, 9, 4];
    $state = 0;
    foreach (str_split(strrev($digits)) as $index => $character) {
        $digit = (int) $character;
        for ($step = 0; $step < $index % 8; $step++) {
            $digit = $permutation[$digit];
        }
        $rotation = (($state % 5) + ($state < 5 ? 1 : -1) * ($digit % 5) + 5) % 5;
        $state = $rotation + (($state >= 5) !== ($digit >= 5) ? 5 : 0);
    }

    return $state === 0;
}

/** Left-to-right digit sums over the 12-digit Luhn arm (base plus C1). */
function luhnValid(string $digits): bool
{
    $sum = 0;
    foreach (str_split($digits) as $index => $character) {
        $product = (int) $character * ($index % 2 === 0 ? 2 : 1);
        $sum += intdiv($product, 10) + $product % 10;
    }

    return $sum % 10 === 0;
}

function hasFormation(string $value, DateTimeImmutable $now): bool
{
    if (preg_match('/^[0-9]{13}$/D', $value) !== 1) {
        return false;
    }
    $year = (int) substr($value, 0, 4);
    $month = (int) substr($value, 4, 2);
    $day = (int) substr($value, 6, 2);

    return checkdate($month, $day, $year)
        && substr($value, 0, 8) <= $now->format('Ymd')
        && luhnValid(substr($value, 0, 12))
        && verhoeffValid(substr($value, 0, 11).$value[12]);
}

it('anchors both independent LU controls on constructed complete-date vectors', function (string $value): void {
    $now = new DateTimeImmutable('9999-12-31');
    expect(hasFormation($value, $now))->toBeTrue()
        ->and(Matricule::check($value, now: $now))->toBeNull();
    foreach ([11, 12] as $position) {
        $wrong = $value;
        $wrong[$position] = (string) (((int) $wrong[$position] + 1) % 10);
        expect(hasFormation($wrong, $now))->toBeFalse();
    }
})->with(['0001010100070', '1900022800056', '2000022999947', '9999123199966', '2026061504253']);

it('declares LU complete-date options and preserves the common Fakeable contract', function (): void {
    expect(is_subclass_of(Matricule::class, Fakeable::class))->toBeTrue();
    $parameters = (new ReflectionMethod(Matricule::class, 'fake'))->getParameters();
    expect(array_map(static fn ($parameter): string => $parameter->getName(), $parameters))->toBe(['birthDate', 'seed', 'now']);
    foreach ($parameters as $parameter) {
        expect($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull();
    }
    expect(Matricule::fake())->toBeInstanceOf(Matricule::class);
});

it('independently verifies LU dates and both checksum arms across 2000 deterministic seeds', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    $failures = [];
    $firstControls = [];
    $secondControls = [];
    for ($seed = 0; $seed < 2000; $seed++) {
        try {
            $number = Matricule::fake(seed: $seed, now: $now);
            $value = $number->value();
            if (! hasFormation($value, $now)
                || Matricule::fake(seed: $seed, now: $now)->value() !== $value
                || Matricule::parse($value, now: $now)->value() !== $value
                || $number->corroborations() !== [Corroboration::Checksum, Corroboration::EmbeddedDate]
                || Matricule::parse(substr($value, 0, 8).'-'.substr($value, 8), now: $now)->value() !== $value) {
                $failures[] = $seed;
            }
            $firstControls[(int) $value[11]] = true;
            $secondControls[(int) $value[12]] = true;
        } catch (Throwable $exception) {
            $failures[] = [$seed, $exception::class];
        }
        if (count($failures) >= 3) {
            break;
        }
    }
    $first = array_keys($firstControls);
    $second = array_keys($secondControls);
    sort($first);
    sort($second);
    expect($failures)->toBe([])->and($first)->toBe(range(0, 9))->and($second)->toBe(range(0, 9));
});

it('honours LU explicit civil dates including leap and four-digit-year boundaries', function (string $date): void {
    $now = new DateTimeImmutable('9999-12-31');
    $birth = new DateTimeImmutable($date.' 23:59:59', new DateTimeZone('Pacific/Kiritimati'));
    foreach ([0, 42, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $number = Matricule::fake(birthDate: $birth, seed: $seed, now: $now);
        expect(substr($number->value(), 0, 8))->toBe(str_replace('-', '', $date))
            ->and(hasFormation($number->value(), $now))->toBeTrue()
            ->and($number->corroborations())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate]);
    }
})->with(['0001-01-01', '1899-12-31', '1900-01-01', '1900-02-28', '1999-12-31', '2000-01-01', '2000-02-29', '2026-06-15', '9999-12-31']);

it('generates LU serial endpoints with leading zeros and independent literal controls', function (): void {
    $date = new DateTimeImmutable('2000-02-29');
    $now = new DateTimeImmutable('2026-06-15');
    // Independent uint32 mulberry32 first draws: seed1216 =2403825 ->000;
    // seed43 =4294155937 ->999 when scaled to1000 choices.
    expect(substr(Matricule::fake(birthDate: $date, seed: 1216, now: $now)->value(), 8, 3))->toBe('000')
        ->and(Matricule::fake(birthDate: $date, seed: 43, now: $now)->value())->toBe('2000022999947');
});

it('separates LU complete-date generation from the broader entry-year parser domain', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    foreach (['0001-01-01', '1850-06-15', '2024-02-29', '9999-12-31'] as $clock) {
        $reference = new DateTimeImmutable($clock);
        $number = Matricule::fake(seed: 42, now: $reference);
        expect(hasFormation($number->value(), $reference))->toBeTrue();
    }
    // Constructed complete-date checks differ from the parser's lawful ability
    // to accept a year of entry with a birth month/day of29February.
    expect(Matricule::check('1985022950767', now: $now))->toBeNull()
        ->and(hasFormation('1985022950767', $now))->toBeFalse();
    expect(Matricule::fake(birthDate: $now, seed: 42, now: $now)->value())->toStartWith('20260615');
});

it('refuses impossible LU date requests before unseeded or seeded random draws', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    foreach ([
        ['birthDate' => $now->modify('+1 day'), 'now' => $now],
        ['birthDate' => $now->setDate(0, 12, 31), 'now' => $now],
        ['birthDate' => $now->setDate(10000, 1, 1), 'now' => $now],
        ['now' => $now->setDate(0, 12, 31)],
        ['now' => $now->setDate(10000, 1, 1)],
        ['now' => $now->setDate(PHP_INT_MIN, 1, 1)],
    ] as $options) {
        foreach ([null, 0, 42, -1] as $seed) {
            mt_srand(819);
            $next = mt_rand();
            mt_srand(819);
            try {
                expect(static fn () => Matricule::fake(...[...$options, 'seed' => $seed]))->toThrow(InvalidArgumentException::class)
                    ->and(mt_rand())->toBe($next);
            } finally {
                mt_srand();
            }
        }
    }
});

it('keeps seeded LU generation isolated from the global RNG and masks seeds to uint32', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    foreach ([[0, 4294967296], [-1, 4294967295], [42, 4294967338], [PHP_INT_MIN, 0], [PHP_INT_MAX, -1]] as [$left, $right]) {
        expect(Matricule::fake(seed: $left, now: $now)->value())->toBe(Matricule::fake(seed: $right, now: $now)->value());
    }
    mt_srand(819);
    $next = mt_rand();
    mt_srand(819);
    try {
        Matricule::fake(seed: 42, now: $now);
        expect(mt_rand())->toBe($next);
    } finally {
        mt_srand();
    }
});

it('keeps LU unsupported options and strict argument failures predictable before draws', function (): void {
    foreach ([
        [static fn () => Matricule::fake(sex: 'female'), Error::class],
        [static fn () => Matricule::fake(serial: 0), Error::class],
        [static fn () => Matricule::fake(birthDate: '2000-01-01'), TypeError::class],
        [static fn () => Matricule::fake(seed: '42'), TypeError::class],
        [static fn () => Matricule::fake(now: '2026-06-15'), TypeError::class],
    ] as [$call, $error]) {
        mt_srand(819);
        $next = mt_rand();
        mt_srand(819);
        try {
            expect($call)->toThrow($error)->and(mt_rand())->toBe($next);
        } finally {
            mt_srand();
        }
    }
});

it('draws only the first supported date when it is also the reference date', function (): void {
    $now = new DateTimeImmutable('0001-01-01', new DateTimeZone('UTC'));
    expect(Matricule::fake(seed: 0, now: $now)->value())->toStartWith('00010101');
});
