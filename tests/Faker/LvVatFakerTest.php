<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Faker;

use DateTimeImmutable;
use Error;
use Stdnum\Contract\Fakeable;
use Stdnum\EU\Vat as EuVat;
use Stdnum\LV\PersonasKods;
use Stdnum\LV\Vat;
use Stdnum\LV\VatFormat;
use TypeError;

/*
 * Source-first: VID, Registracija PVN maksataju registra2025.gada,
 *31.07.2025 p24: 'Kads ir PVN numurs' -> registration number or personal code
 * with LV prefix, for general registration. Current Natural Persons Register
 * Act6(2):3[2-9] plus nine random0..9, including final digit; no legacy checksum.
 * https://www.vid.gov.lv/lv/media/31106/download
 * https://likumi.lv/ta/id/296185-fizisko-personu-registra-likums
 */
it('declares the modern personal-code subset for Latvian VAT generation', function (): void {
    expect(is_subclass_of(Vat::class, Fakeable::class))->toBeTrue()
        ->and(array_map(static fn ($p): string => $p->getName(), (new \ReflectionMethod(Vat::class, 'fake'))->getParameters()))->toBe(['seed', 'now'])
        ->and(Vat::fake()->value())->toMatch('/^3[2-9][0-9]{9}$/D')
        ->and(Vat::fake(42)->value())->toBe(Vat::fake(seed: 42)->value());
});

it('independently verifies 2000 modern personal Latvian VAT values and EU attachment', function (): void {
    $failures = $prefixes = $digits = [];
    foreach (range(0, 1999) as $seed) {
        try {
            $number = Vat::fake(seed: $seed);
            $value = $number->value();
            $prefixes[$value[1]] = true;
            foreach (range(2, 10) as $position) {
                $digits[$position][(int) $value[$position]] = true;
            }
            if (preg_match('/^3[2-9][0-9]{9}$/D', $value) !== 1
                || Vat::fake(seed: $seed)->value() !== $value
                || PersonasKods::fake(seed: $seed)->value() !== $value
                || Vat::parse($value)->value() !== $value
                || Vat::fromNationalNumber($value)->value() !== $value
                || Vat::parse($number->format(VatFormat::Separated))->value() !== $value
                || EuVat::parse('LV'.$value)->value() !== 'LV'.$value
                || $number->corroborations() !== [] || $number->compact() !== $value
                || $number->jsonSerialize() !== $value || (string) $number !== $value
                || $number->existenceCountryCode() !== 'LV' || $number->existenceNationalNumber() !== $value) {
                $failures[] = $seed;
            }
        } catch (\Throwable $error) {
            $failures[] = [$seed, $error::class];
        }
    }
    expect($failures)->toBe([])->and($prefixes)->toHaveCount(8);
    foreach ($digits as $seen) {
        expect($seen)->toHaveCount(10);
    }
});

it('keeps every Latvian personal VAT final digit free rather than applying legacy controls', function (): void {
    foreach (range(0, 49) as $seed) {
        $body = substr(Vat::fake(seed: $seed)->value(), 0, 10);
        foreach (range(0, 9) as $digit) {
            expect(Vat::parse($body.$digit)->corroborations())->toBe([])
                ->and(EuVat::parse('LV'.$body.$digit)->value())->toBe('LV'.$body.$digit);
        }
    }
});

it('ignores Latvian VAT clocks even before modern code allocation began', function (): void {
    $base = new DateTimeImmutable('2026-06-15');
    foreach ([PHP_INT_MIN, -1, 0, 42, PHP_INT_MAX] as $seed) {
        $expected = Vat::fake(seed: $seed)->value();
        foreach ([new DateTimeImmutable('0001-01-01'), new DateTimeImmutable('2017-06-30'), new DateTimeImmutable('2017-07-01'), $base->setDate(10000, 1, 1), $base->setDate(PHP_INT_MIN, 1, 1)] as $clock) {
            expect(Vat::fake(seed: $seed, now: $clock)->value())->toBe($expected);
        }
    }
});

it('rejects unsupported Latvian VAT options and wrong strict types before drawing', function (): void {
    foreach ([
        [static fn () => Vat::fake(birthDate: new DateTimeImmutable('2000-01-01')), Error::class],
        [static fn () => Vat::fake(sex: 'male'), Error::class],
        [static fn () => Vat::fake(legal: true), Error::class],
        [static fn () => Vat::fake(legacy: true), Error::class],
        [static fn () => Vat::fake(seed: '42'), TypeError::class],
        [static fn () => Vat::fake(now: '2026-06-15'), TypeError::class],
    ] as [$call, $error]) {
        mt_srand(654);
        $next = mt_rand();
        mt_srand(654);
        try {
            expect($call)->toThrow($error)->and(mt_rand())->toBe($next);
        } finally {
            mt_srand();
        }
    }
});

it('isolates Latvian VAT RNG and preserves equivalent uint32 seeds', function (): void {
    mt_srand(876);
    $next = mt_rand();
    mt_srand(876);
    try {
        $value = Vat::fake(seed: 42)->value();
        expect(mt_rand())->toBe($next)->and(Vat::fake(seed: 4_294_967_338)->value())->toBe($value)
            ->and(Vat::fake(seed: -1)->value())->toBe(Vat::fake(seed: 4_294_967_295)->value());
    } finally {
        mt_srand();
    }
});
