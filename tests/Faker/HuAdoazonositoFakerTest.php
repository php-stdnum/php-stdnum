<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Faker;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Stdnum\Contract\Fakeable;
use Stdnum\HU\Adoazonosito;

/*
 * Spec-first: Act XX of 1996, Annex 1, consolidated state 2026.10.01.
 * https://njt.jog.gov.hu/jogszabaly/1996-20-00-00
 * Literal epoch counts and synthetic dot products are independently derived.
 * The serial has no sex/region semantics; residue 10 cannot be assigned.
 */
function adoFakerSpecValid(string $value): bool
{
    if (preg_match('/^8\d{9}$/D', $value) !== 1) {
        return false;
    }
    $sum = -((int) $value[9]);
    foreach (str_split(substr($value, 0, 9)) as $position => $digit) {
        $sum += ($position + 1) * (int) $digit;
    }

    return $sum % 11 === 0;
}

function adoFakerSpecDate(string $value): string
{
    // A timestamp inversion, independent of the production date-difference path.
    $epoch = (new DateTimeImmutable('1867-01-01', new DateTimeZone('UTC')))->getTimestamp();

    return (new DateTimeImmutable('@'.($epoch + 86400 * (int) substr($value, 1, 5))))->format('Y-m-d');
}

it('anchors the Hungarian epoch and all five date-digit boundaries', function (string $iso, string $field, string $value): void {
    expect(adoFakerSpecDate($value))->toBe($iso)
        ->and(substr($value, 1, 5))->toBe($field)
        ->and(adoFakerSpecValid($value))->toBeTrue()
        ->and(Adoazonosito::check($value, new DateTimeImmutable('2150-01-01')))->toBeNull()
        ->and(adoFakerSpecValid(substr($value, 0, 9).(((int) $value[9] + 1) % 10)))->toBeFalse();
})->with([
    ['1867-01-01', '00000', '8000000008'],
    ['1867-01-02', '00001', '8000010003'],
    ['1900-01-01', '12053', '8120530004'],
    ['2000-02-29', '48636', '8486360005'],
    ['2140-10-15', '99999', '8999999998'],
]);

it('generates 2000 Hungarian formations using an independent weighted congruence', function (): void {
    expect(is_subclass_of(Adoazonosito::class, Fakeable::class))->toBeTrue();
    $now = new DateTimeImmutable('2150-01-01');
    $failures = [];
    $checks = [];
    foreach (range(0, 1999) as $seed) {
        $value = Adoazonosito::fake(seed: $seed, now: $now)->value();
        $date = adoFakerSpecDate($value);
        $checks[(int) $value[9]] = true;
        if (! adoFakerSpecValid($value) || $date < '1867-01-01' || $date > '2140-10-15'
            || Adoazonosito::check($value, $now) !== null
            || Adoazonosito::fake(seed: $seed, now: $now)->value() !== $value) {
            $failures[] = $seed;
        }
    }
    ksort($checks);
    expect($failures)->toBe([])->and(array_keys($checks))->toBe(range(0, 9));
});

it('honours Hungarian civil dates without an epoch off-by-one', function (string $iso, string $field): void {
    $value = Adoazonosito::fake(birthDate: new DateTimeImmutable($iso.' 00:00:01', new DateTimeZone('Pacific/Kiritimati')), seed: 42, now: new DateTimeImmutable('2150-01-01'))->value();
    expect(substr($value, 1, 5))->toBe($field)
        ->and(adoFakerSpecDate($value))->toBe($iso)
        ->and(adoFakerSpecValid($value))->toBeTrue();
})->with([
    ['1867-01-01', '00000'], ['1867-01-02', '00001'],
    ['1900-01-01', '12053'], ['2000-02-29', '48636'], ['2140-10-15', '99999'],
]);

it('uses only representable Hungarian serials including zero and 999', function (): void {
    $serials = $residues = [];
    foreach (range(0, 1999) as $seed) {
        $value = Adoazonosito::fake(birthDate: new DateTimeImmutable('1867-01-01'), seed: $seed, now: new DateTimeImmutable('2026-06-15'))->value();
        $serials[(int) substr($value, 6, 3)] = true;
        $residues[(int) $value[9]] = true;
        expect(adoFakerSpecValid($value))->toBeTrue();
    }
    expect(isset($serials[0]))->toBeTrue()->and(isset($serials[999]))->toBeTrue()
        ->and(adoFakerSpecValid('8000000016'))->toBeTrue()
        // For body 800000007 the weighted sum is 71, whose remainder is 5.
        ->and(adoFakerSpecValid('8000000075'))->toBeTrue();
});

it('clips Hungarian birth-date draws at now and the five-digit maximum', function (): void {
    foreach (['1867-01-01', '2024-02-29', '9999-12-31'] as $iso) {
        foreach (range(0, 31) as $seed) {
            $value = Adoazonosito::fake(seed: $seed, now: new DateTimeImmutable($iso))->value();
            expect(adoFakerSpecDate($value) <= $iso)->toBeTrue()->and(adoFakerSpecValid($value))->toBeTrue();
            if ($iso === '1867-01-01') {
                expect(substr($value, 1, 5))->toBe('00000');
            }
        }
    }
});

it('refuses impossible Hungarian dates before consuming global randomness', function (array $options): void {
    mt_srand(9803);
    $expected = mt_rand();
    mt_srand(9803);
    expect(fn () => Adoazonosito::fake(...$options))->toThrow(InvalidArgumentException::class);
    expect(mt_rand())->toBe($expected);
})->with([
    [['now' => new DateTimeImmutable('1866-12-31')]],
    [['birthDate' => new DateTimeImmutable('1866-12-31')]],
    [['birthDate' => new DateTimeImmutable('2140-10-16'), 'now' => new DateTimeImmutable('2150-01-01')]],
    [['birthDate' => new DateTimeImmutable('2026-06-16'), 'now' => new DateTimeImmutable('2026-06-15')]],
    [['now' => new DateTimeImmutable('+10000-01-01')]],
]);

it('keeps Hungarian seeded draws isolated and arguments strict', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    mt_srand(12345);
    $expected = mt_rand();
    mt_srand(12345);
    $value = Adoazonosito::fake(seed: 42, now: $now)->value();
    expect(mt_rand())->toBe($expected)
        ->and(Adoazonosito::fake(seed: 4294967338, now: $now)->value())->toBe($value)
        ->and(Adoazonosito::fake(seed: -4294967254, now: $now)->value())->toBe($value)
        ->and(fn () => Adoazonosito::fake(birthDate: '2000-01-01'))->toThrow(\TypeError::class)
        ->and(fn () => Adoazonosito::fake(sex: 'male'))->toThrow(\Error::class);
});
