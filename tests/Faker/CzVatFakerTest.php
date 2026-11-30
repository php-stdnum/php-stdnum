<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Tests\Faker\CzVat;

use DateTimeImmutable;
use DateTimeZone;
use Error;
use InvalidArgumentException;
use ReflectionMethod;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\CZ\Rc;
use Stdnum\CZ\Vat;
use Stdnum\EU\Vat as EuVat;
use Stdnum\Kind;
use Throwable;
use TypeError;

/*
 * Spec-first personal DIČ: zákon280/2009 §130(1),(3) attaches CZ+rodné číslo.
 * Act133/2000 §13 and MV guidance specify the RČ formation. Scope is ordinary
 * dates1900..2053, avoiding the parser's nine-digit leading6 VČP overlap.
 * All literals are independently constructed synthetic values, never holders.
 */

/** Independent personal DIČ date/width/parity and alternating-decimal-sum check. */
function hasPersonalFormation(string $value, DateTimeImmutable $now, ?string $date = null, ?string $sex = null): bool
{
    if (preg_match('/^[0-9]{9,10}$/D', $value) !== 1 || (strlen($value) === 9 && $value[0] === '6')) {
        return false;
    }
    $ten = strlen($value) === 10;
    $yy = (int) substr($value, 0, 2);
    $year = $ten ? ($yy < 54 ? 2000 : 1900) + $yy : ($yy < 54 ? 1900 : 1800) + $yy;
    $month = (int) substr($value, 2, 2);
    $female = $month > 50;
    if ($female) {
        $month -= 50;
    }
    $day = (int) substr($value, 4, 2);
    $civil = sprintf('%04d-%02d-%02d', $year, $month, $day);
    if (! checkdate($month, $day, $year) || $civil < '1900-01-01' || $civil > '2053-12-31'
        || $civil > $now->format('Y-m-d') || ($date !== null && $civil !== $date)
        || ($sex !== null && ($female ? 'female' : 'male') !== $sex)
        || $ten !== ($civil >= '1954-01-01') || (int) substr($value, 6) < 1) {
        return false;
    }
    $sum = 0;
    foreach (str_split(strrev($value)) as $position => $digit) {
        $sum += ($position % 2 === 0 ? 1 : -1) * (int) $digit;
    }

    return ! $ten || $sum % 11 === 0;
}

it('anchors personal Czech VAT attachment national canonical form and both historical widths', function (string $value, string $date, string $sex): void {
    $now = new DateTimeImmutable('2150-06-15');
    expect(hasPersonalFormation($value, $now, $date, $sex))->toBeTrue()
        ->and(Vat::parse('CZ'.$value, now: $now)->value())->toBe($value)
        ->and(Vat::fromNationalNumber($value, now: $now)->value())->toBe($value)
        ->and(Vat::parse($value, now: $now)->isNaturalPerson)->toBeTrue()
        ->and(substr(EuVat::parse('CZ'.$value, now: $now)->value(), 2))->toBe($value);
})->with([
    ['000101001', '1900-01-01', 'male'],
    ['536231999', '1953-12-31', 'female'],
    ['5401010010', '1954-01-01', 'male'],
    ['0052290007', '2000-02-29', 'female'],
    ['5362310008', '2053-12-31', 'female'],
]);

it('exposes the optional personal birthDate sex seed and now CZ VAT signature', function (): void {
    expect(is_subclass_of(Vat::class, Fakeable::class))->toBeTrue()
        ->and(is_subclass_of(Vat::class, NationalVatNumber::class))->toBeTrue();
    $parameters = (new ReflectionMethod(Vat::class, 'fake'))->getParameters();
    expect(array_map(static fn ($parameter): string => $parameter->getName(), $parameters))->toBe(['birthDate', 'sex', 'seed', 'now']);
    foreach ($parameters as $parameter) {
        expect($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull();
    }
    expect(Vat::fake())->toBeInstanceOf(Vat::class);
});

it('independently checks 2000 personal CZ VAT seeds in default nine and ten digit branches', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    $failures = [];
    $widths = [];
    $sexes = [];
    foreach ([null, '1900-01-01', '2000-02-29'] as $date) {
        for ($seed = 0; $seed < 2000; $seed++) {
            try {
                $birth = $date === null ? null : new DateTimeImmutable($date);
                $number = Vat::fake(birthDate: $birth, seed: $seed, now: $now);
                $value = $number->value();
                if (! hasPersonalFormation($value, $now, $date) || ! $number->isNaturalPerson
                    || $number->kinds() !== [Kind::Vat, Kind::Tax, Kind::Person]
                    || Vat::fake(birthDate: $birth, seed: $seed, now: $now)->value() !== $value
                    || Vat::fromNationalNumber($value, now: $now)->value() !== $value
                    || substr(EuVat::parse('CZ'.$value, now: $now)->value(), 2) !== $value
                    || EuVat::parse('CZ'.$value, now: $now)->value() !== 'CZ'.$value) {
                    $failures[] = [$date, $seed];
                }
                $widths[strlen($value)] = true;
                $sexes[(int) substr($value, 2, 2) > 50 ? 'female' : 'male'] = true;
            } catch (Throwable $exception) {
                $failures[] = [$date, $seed, $exception::class];
            }
            if (count($failures) >= 3) {
                break 2;
            }
        }
    }
    $seenWidths = array_keys($widths);
    $seenSexes = array_keys($sexes);
    sort($seenWidths);
    sort($seenSexes);
    expect($failures)->toBe([])->and($seenWidths)->toBe([9, 10])->and($seenSexes)->toBe(['female', 'male']);
});

it('preserves personal CZ VAT exact civil date and sex at year width and leap boundaries', function (string $date): void {
    $now = new DateTimeImmutable('2150-06-15');
    $birth = new DateTimeImmutable($date.' 00:30:00', new DateTimeZone('Pacific/Kiritimati'));
    foreach (['male', 'female'] as $sex) {
        foreach ([0, 42, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
            $value = Vat::fake(birthDate: $birth, sex: $sex, seed: $seed, now: $now)->value();
            expect(hasPersonalFormation($value, $now, $date, $sex))->toBeTrue()
                ->and($value)->toBe(Rc::fake(birthDate: $birth, sex: $sex, seed: $seed, now: $now)->value());
        }
    }
})->with(['1900-01-01', '1900-02-28', '1953-12-31', '1954-01-01', '1999-12-31', '2000-01-01', '2000-02-29', '2053-12-31']);

it('keeps CZ personal VAT generation separate from the parser leading6 VCP overlap', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    foreach (['600101001', '696231999'] as $overlap) {
        expect(Rc::check($overlap, now: $now))->toBeNull()
            ->and(Vat::parse($overlap, now: $now)->isNaturalPerson)->toBeFalse()
            ->and(hasPersonalFormation($overlap, $now))->toBeFalse();
    }
    foreach (['1854-01-01', '1859-12-31', '1860-01-01', '1869-12-31', '1870-01-01', '1899-12-31'] as $date) {
        expect(static fn () => Vat::fake(birthDate: new DateTimeImmutable($date), seed: 42, now: $now))->toThrow(InvalidArgumentException::class);
    }
});

it('covers personal CZ VAT serial endpoints and canonical prefix handling', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    $historical = new DateTimeImmutable('1953-12-31');
    expect(Vat::fake(birthDate: $historical, sex: 'male', seed: 1216, now: $now)->value())->toBe('531231001')
        ->and(Vat::fake(birthDate: $historical, sex: 'female', seed: 43, now: $now)->value())->toBe('536231999');
    $modern = new DateTimeImmutable('1954-01-01');
    expect(Vat::fake(birthDate: $modern, sex: 'male', seed: 1216, now: $now)->value())->toBe('5401010010')
        ->and(Vat::fake(birthDate: $modern, sex: 'female', seed: 43, now: $now)->value())->toBe('5451019992')
        ->and(Vat::check('CZCZ5401010010', now: $now))->not->toBeNull()
        ->and(EuVat::check('CZCZ5401010010', now: $now))->not->toBeNull();
});

it('bounds personal CZ VAT default dates by today and the finite generation domain', function (): void {
    foreach (['1900-01-01', '1900-01-02', '1954-01-01', '2024-02-29', '2150-06-15', '9999-12-31'] as $clock) {
        $now = new DateTimeImmutable($clock);
        foreach ([0, 42, 999, -1] as $seed) {
            expect(hasPersonalFormation(Vat::fake(seed: $seed, now: $now)->value(), $now))->toBeTrue();
        }
    }
    $now = new DateTimeImmutable('2026-06-15 00:30:00', new DateTimeZone('Pacific/Kiritimati'));
    expect(hasPersonalFormation(Vat::fake(birthDate: $now, sex: 'female', seed: 42, now: $now)->value(), $now, '2026-06-15', 'female'))->toBeTrue();
});

it('refuses impossible personal CZ VAT requests before drawing for every seed', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    foreach ([
        ['birthDate' => new DateTimeImmutable('1899-12-31'), 'now' => $now],
        ['birthDate' => new DateTimeImmutable('2054-01-01'), 'now' => new DateTimeImmutable('2150-06-15')],
        ['birthDate' => $now->modify('+1 day'), 'now' => $now],
        ['birthDate' => $now->setDate(10000, 1, 1), 'now' => $now],
        ['now' => new DateTimeImmutable('1899-12-31')],
        ['now' => $now->setDate(10000, 1, 1)],
        ['now' => $now->setDate(PHP_INT_MIN, 1, 1)],
        ['sex' => 'Female', 'now' => $now],
        ['sex' => '', 'now' => $now],
    ] as $options) {
        foreach ([null, 0, 42, -1] as $seed) {
            mt_srand(491);
            $next = mt_rand();
            mt_srand(491);
            try {
                expect(static fn () => Vat::fake(...[...$options, 'seed' => $seed]))->toThrow(InvalidArgumentException::class)
                    ->and(mt_rand())->toBe($next);
            } finally {
                mt_srand();
            }
        }
    }
});

it('keeps personal CZ VAT uint32 seeds positional options and seeded RNG isolation', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    foreach ([[0, 4294967296], [-1, 4294967295], [42, 4294967338], [PHP_INT_MIN, 0], [PHP_INT_MAX, -1]] as [$left, $right]) {
        expect(Vat::fake(seed: $left, now: $now)->value())->toBe(Vat::fake(seed: $right, now: $now)->value());
    }
    $birth = new DateTimeImmutable('2000-02-29');
    expect(Vat::fake($birth, 'male', 42, $now)->value())->toBe(Vat::fake(birthDate: $birth, sex: 'male', seed: 42, now: $now)->value());
    mt_srand(491);
    $next = mt_rand();
    mt_srand(491);
    try {
        Vat::fake(seed: 42, now: $now);
        expect(mt_rand())->toBe($next);
    } finally {
        mt_srand();
    }
});

it('keeps personal CZ VAT strict types and unspecified branch selectors before draws', function (): void {
    foreach ([
        [static fn () => Vat::fake(branch: 'ico'), Error::class],
        [static fn () => Vat::fake(serial: 1), Error::class],
        [static fn () => Vat::fake(sex: 1), TypeError::class],
        [static fn () => Vat::fake(birthDate: '2000-01-01'), TypeError::class],
        [static fn () => Vat::fake(seed: '42'), TypeError::class],
        [static fn () => Vat::fake(now: '2026-06-15'), TypeError::class],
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
