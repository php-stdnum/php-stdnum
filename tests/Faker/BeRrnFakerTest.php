<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Faker;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Stdnum\BE\Rrn;
use Stdnum\BE\RrnFormat;
use Stdnum\Contract\Fakeable;

/*
 * Spec-first: IBZ, I.T.000, version 15.05.2016, pp.1 and 3-4.
 * https://www.ibz.rrn.fgov.be/sites/default/files/documents/nl/rijksregister/onderrichtingen/IT-lijst/IT000_Rijksregisternummer.pdf
 * Synthetic vectors and the divisibility invariant are independent of production
 * helpers. Complete ordinary 1900..2099 dates only; no allocation claim.
 */
function rrnFakerSpecDate(string $value): string
{
    $body = (int) substr($value, 0, 9);
    $control = (int) substr($value, 9);
    $century = ($body + $control) % 97 === 0 ? 1900 : 2000;

    return sprintf('%04d-%s-%s', $century + (int) substr($value, 0, 2), substr($value, 2, 2), substr($value, 4, 2));
}

function rrnFakerSpecValid(string $value): bool
{
    if (preg_match('/^\d{11}$/D', $value) !== 1) {
        return false;
    }
    $date = rrnFakerSpecDate($value);
    $year = (int) substr($date, 0, 4);
    $counter = (int) substr($value, 6, 3);
    $check = (int) substr($value, 9);
    $fullBody = ($year >= 2000 ? 2000000000 : 0) + (int) substr($value, 0, 9);

    return $counter >= 1 && $counter <= 998 && $check >= 1 && $check <= 97
        && ($fullBody + $check) % 97 === 0
        && checkdate((int) substr($value, 2, 2), (int) substr($value, 4, 2), $year);
}

it('anchors RRN centuries and endpoint counters independently', function (string $value, string $date): void {
    expect(rrnFakerSpecValid($value))->toBeTrue()
        ->and(rrnFakerSpecDate($value))->toBe($date)
        ->and(Rrn::check($value, new DateTimeImmutable('2150-01-01')))->toBeNull()
        ->and(rrnFakerSpecValid(substr($value, 0, 9).'00'))->toBeFalse();
})->with([
    ['00010100173', '1900-01-01'],
    ['00010100272', '1900-01-01'],
    ['99123199742', '1999-12-31'],
    ['00010100105', '2000-01-01'],
    ['00022999818', '2000-02-29'],
]);

it('declares RRN generation and preserves complete date and sex over 2000 seeds', function (): void {
    expect(is_subclass_of(Rrn::class, Fakeable::class))->toBeTrue();
    $now = new DateTimeImmutable('2150-06-15');
    $failures = [];
    $centuries = [];
    foreach (range(0, 1999) as $seed) {
        $sex = $seed % 2 === 0 ? 'male' : 'female';
        $value = Rrn::fake(sex: $sex, seed: $seed, now: $now)->value();
        $date = rrnFakerSpecDate($value);
        $centuries[substr($date, 0, 2)] = true;
        if (! rrnFakerSpecValid($value) || $date < '1900-01-01' || $date > '2099-12-31'
            || ((int) $value[8]) % 2 !== ($sex === 'male' ? 1 : 0)
            || Rrn::check($value, $now) !== null
            || Rrn::fake(sex: $sex, seed: $seed, now: $now)->value() !== $value) {
            $failures[] = $seed;
        }
    }
    ksort($centuries);
    expect($failures)->toBe([])->and(array_keys($centuries))->toBe([19, 20]);
});

it('honours exact RRN dates at century leap and range boundaries', function (string $iso): void {
    $now = new DateTimeImmutable('2099-12-31');
    foreach (['male', 'female'] as $sex) {
        $value = Rrn::fake(birthDate: new DateTimeImmutable($iso.' 23:59:59', new DateTimeZone('Pacific/Kiritimati')), sex: $sex, seed: 42, now: $now);
        expect(rrnFakerSpecDate($value->value()))->toBe($iso)
            ->and(rrnFakerSpecValid($value->value()))->toBeTrue()
            ->and(Rrn::parse($value->format(RrnFormat::Separated), $now)->value())->toBe($value->value());
    }
})->with(['1900-01-01', '1900-03-01', '1999-12-31', '2000-01-01', '2000-02-29', '2099-12-31']);

it('reaches both RRN counter endpoints for each parity without 000 or 999', function (): void {
    foreach ([781 => 1, 43 => 997] as $seed => $maleCounter) {
        foreach (['male' => $maleCounter, 'female' => $maleCounter + 1] as $sex => $counter) {
            $value = Rrn::fake(birthDate: new DateTimeImmutable('2000-01-01'), sex: $sex, seed: $seed, now: new DateTimeImmutable('2026-06-15'))->value();
            expect((int) substr($value, 6, 3))->toBe($counter);
        }
    }
});

it('clips RRN default dates to now including its only available day', function (): void {
    foreach (['1900-01-01', '2024-02-29', '2026-06-15', '9999-12-31'] as $iso) {
        $now = new DateTimeImmutable($iso);
        foreach (range(0, 31) as $seed) {
            $value = Rrn::fake(seed: $seed, now: $now)->value();
            expect(rrnFakerSpecDate($value) <= $iso)->toBeTrue()
                ->and(rrnFakerSpecValid($value))->toBeTrue();
            if ($iso === '1900-01-01') {
                expect(rrnFakerSpecDate($value))->toBe($iso);
            }
        }
    }
});

it('refuses impossible RRN options before consuming global randomness', function (array $options): void {
    mt_srand(9801);
    $expected = mt_rand();
    mt_srand(9801);
    expect(fn () => Rrn::fake(...$options))->toThrow(InvalidArgumentException::class);
    expect(mt_rand())->toBe($expected);
})->with([
    [['sex' => 'Male']], [['sex' => '']], [['sex' => 'other']],
    [['now' => new DateTimeImmutable('1899-12-31')]],
    [['birthDate' => new DateTimeImmutable('1899-12-31')]],
    [['birthDate' => new DateTimeImmutable('2100-01-01'), 'now' => new DateTimeImmutable('2150-01-01')]],
    [['birthDate' => new DateTimeImmutable('2026-06-16'), 'now' => new DateTimeImmutable('2026-06-15')]],
    [['now' => new DateTimeImmutable('+10000-01-01')]],
]);

it('keeps RRN seed equivalence strict arguments and global RNG isolation', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    mt_srand(12345);
    $expected = mt_rand();
    mt_srand(12345);
    $value = Rrn::fake(seed: 42, now: $now)->value();
    expect(mt_rand())->toBe($expected)
        ->and(Rrn::fake(seed: 42 + 4294967296, now: $now)->value())->toBe($value)
        ->and(Rrn::fake(seed: -4294967254, now: $now)->value())->toBe($value)
        ->and(fn () => Rrn::fake(sex: 1))->toThrow(\TypeError::class)
        ->and(fn () => Rrn::fake(serial: 1))->toThrow(\Error::class);
});
