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
use Stdnum\FR\Nir;
use Stdnum\FR\NirFormat;
use Throwable;

/* INSEE NIR XML schema §§3.1/4.1; INSEE RNIPP article (29 November 2022),
 * Coulommiers 77131; DGFiP Annexe 2, January 2023, ordinary order001..999.
 * https://xml.insee.fr/schema/nir.html
 * https://www.insee.fr/fr/information/6665188
 * https://www.amue.fr/fileadmin/amue/ressources-humaines/veille-reglementaire/2023/JANV/3.pdf
 * All vectors below are independently constructed, not issued identifiers. */
function nirFakerSpecControl(string $body): int
{
    // Independent long division, without the production mod-97 helper.
    $remainder = 0;
    foreach (str_split($body) as $digit) {
        $remainder = (10 * $remainder + (int) $digit) % 97;
    }

    return 97 - $remainder;
}

it('pins independent synthetic NIR controls and the zero remainder', function (string $body, int $check): void {
    expect(nirFakerSpecControl($body))->toBe($check)
        ->and(Nir::parse($body.sprintf('%02d', $check))->value())->toBe($body.sprintf('%02d', $check));
})->with([
    ['1211277131001', 87], ['1000177131001', 67], ['2000277131999', 5],
    ['1991277131999', 20], ['1000277131999', 55], ['1000177131068', 97],
]);

it('generates 2000 independent NIR formations without inferring a full birth date', function (): void {
    expect(is_subclass_of(Nir::class, Fakeable::class))->toBeTrue();
    $errors = $months = $controls = $sexes = [];
    $now = new DateTimeImmutable('2099-12-31');
    for ($seed = 0; $seed < 2000; $seed++) {
        try {
            $sex = $seed % 2 === 0 ? 'male' : 'female';
            $number = Nir::fake(sex: $sex, seed: $seed, now: $now);
            $value = $number->value();
            $months[(int) substr($value, 3, 2)] = true;
            $controls[(int) substr($value, 13)] = true;
            $sexes[$value[0]] = true;
            if (preg_match('/^[12][0-9]{2}(?:0[1-9]|1[0-2])77131[0-9]{5}$/D', $value) !== 1
                || (int) substr($value, 10, 3) < 1 || (int) substr($value, 10, 3) > 999
                || $value[0] !== ($sex === 'male' ? '1' : '2')
                || (int) substr($value, 13) !== nirFakerSpecControl(substr($value, 0, 13))
                || Nir::fake(sex: $sex, seed: $seed, now: $now)->value() !== $value
                || Nir::parse($number->format(NirFormat::Separated))->value() !== $value) {
                $errors[] = $seed;
            }
        } catch (Throwable $e) {
            $errors[] = [$seed, $e::class];
        }
    }
    ksort($months);
    ksort($controls);
    expect($errors)->toBe([])->and(array_keys($months))->toBe(range(1, 12))
        ->and(array_keys($controls))->toBe(range(1, 97))->and($sexes)->toHaveCount(2);
});

it('projects a supplied NIR civil date to its year and month fields', function (string $day): void {
    $date = new DateTimeImmutable($day.' 00:01:00', new DateTimeZone('Pacific/Kiritimati'));
    foreach (['male' => '1', 'female' => '2'] as $sex => $field) {
        $number = Nir::fake(birthDate: $date, sex: $sex, seed: 42, now: new DateTimeImmutable('2099-12-31'));
        expect(substr($number->value(), 0, 5))->toBe($field.$date->format('ym'))
            ->and(substr($number->value(), 5, 5))->toBe('77131')
            ->and(Nir::check($number->value()))->toBeNull();
    }
})->with(['1900-01-01', '1900-03-01', '1999-12-31', '2000-02-29', '2099-12-31']);

it('does not claim that NIR encodes a day or century', function (): void {
    $now = new DateTimeImmutable('2099-12-31');
    $first = Nir::fake(new DateTimeImmutable('1900-01-01'), 'male', 42, $now)->value();
    expect(Nir::fake(new DateTimeImmutable('1900-01-31'), 'male', 42, $now)->value())->toBe($first)
        ->and(Nir::fake(new DateTimeImmutable('2000-01-01'), 'male', 42, $now)->value())->toBe($first);
});

it('reaches both ordinary NIR order endpoints without retries', function (): void {
    foreach ([43 => '999', 1216 => '001'] as $seed => $order) {
        $n = Nir::fake(new DateTimeImmutable('2000-01-01'), 'male', $seed, new DateTimeImmutable('2026-06-15'));
        expect(substr($n->value(), 10, 3))->toBe($order)
            ->and((int) substr($n->value(), 13))->toBe(nirFakerSpecControl(substr($n->value(), 0, 13)));
    }
});

it('bounds NIR dates by the supplied civil clock', function (): void {
    foreach (['1900-01-01', '1924-02-29', '2026-06-15', '9999-12-31'] as $clock) {
        $now = new DateTimeImmutable($clock);
        for ($seed = 0; $seed < 40; $seed++) {
            $v = Nir::fake(seed: $seed, now: $now)->value();
            expect(nirFakerSpecControl(substr($v, 0, 13)))->toBe((int) substr($v, 13));
            if ($clock === '1900-01-01') {
                expect(substr($v, 1, 4))->toBe('0001');
            }
        }
    }
});

it('refuses an impossible NIR request before drawing', function (array $options): void {
    mt_srand(787);
    $next = mt_rand();
    mt_srand(787);
    expect(fn () => Nir::fake(...$options))->toThrow(InvalidArgumentException::class)
        ->and(mt_rand())->toBe($next);
})->with([
    [['sex' => 'Male']], [['sex' => '']],
    [['now' => new DateTimeImmutable('1899-12-31')]],
    [['birthDate' => new DateTimeImmutable('1899-12-31')]],
    [['birthDate' => new DateTimeImmutable('2100-01-01'), 'now' => new DateTimeImmutable('2150-01-01')]],
    [['birthDate' => new DateTimeImmutable('2026-06-16'), 'now' => new DateTimeImmutable('2026-06-15')]],
    [['now' => new DateTimeImmutable('+10000-01-01')]],
]);

it('preserves NIR strict options seed normalization and RNG isolation', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    expect(Nir::fake()->value())->toHaveLength(15);
    foreach ([0, 42, -1, 4294967296, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(787);
        $next = mt_rand();
        mt_srand(787);
        $v = Nir::fake(null, null, $seed, $now)->value();
        expect(Nir::fake(seed: $seed, now: $now)->value())->toBe($v)
            ->and(Nir::fake(seed: $seed & 0xFFFFFFFF, now: $now)->value())->toBe($v)
            ->and(mt_rand())->toBe($next);
    }
    expect(fn () => Nir::fake(seed: '42'))->toThrow(\TypeError::class)
        ->and(fn () => Nir::fake(birthDate: '2000-01-01'))->toThrow(\TypeError::class)
        ->and(fn () => Nir::fake(place: '77131'))->toThrow(\Error::class)
        ->and(fn () => Nir::fake(reserved: true))->toThrow(\Error::class);
});

it('uses the first seeded draw for French sex when the birth date is supplied', function (): void {
    $date = new DateTimeImmutable('2000-02-29 UTC');
    // A supplied birth date leaves the first reference mulberry32 draw for sex.
    foreach ([0 => '1', 14 => '1', 1 => '2', 2 => '2'] as $seed => $leading) {
        expect(Nir::fake(birthDate: $date, seed: $seed, now: $date)->compact()[0])->toBe($leading);
    }
});
