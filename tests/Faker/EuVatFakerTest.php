<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Tests\Faker\EuVat;

use DateTimeImmutable;
use Error;
use InvalidArgumentException;
use ReflectionMethod;
use Stdnum\Contract\Fakeable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\DE\Vat as GermanVat;
use Stdnum\EU\Vat;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Throwable;
use TypeError;

/** @return array<string, class-string<NationalVatNumber&Fakeable>> */
function delegates(): array
{
    $classes = [];
    foreach (Registry::all() as $entry) {
        $class = $entry['class'];
        if ($entry['kind'] === Kind::Vat->value
            && is_a($class, NationalVatNumber::class, true)
            && is_a($class, Fakeable::class, true)) {
            $classes[$entry['iso']] = $class;
        }
    }
    ksort($classes);

    return $classes;
}

it('exposes the approved optional country seed and clock dispatcher API', function (): void {
    expect(is_subclass_of(Vat::class, Fakeable::class))->toBeTrue();
    $parameters = (new ReflectionMethod(Vat::class, 'fake'))->getParameters();
    expect(array_map(static fn ($p): string => $p->getName(), $parameters))->toBe(['country', 'seed', 'now']);
    foreach ($parameters as $parameter) {
        expect($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull();
    }
    expect(Vat::fake()->country)->toBe(Iso::DE);
});

it('uses Germany without a country draw and independently checks 2000 default controls', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    $errors = [];
    for ($seed = 0; $seed < 2000; $seed++) {
        try {
            $number = Vat::fake(seed: $seed, now: $now);
            $national = $number->existenceNationalNumber();
            // BMF DE formation, EU VAT: independent product recurrence over
            // the eight body digits, expressed differently from the shared helper.
            $product = 10;
            foreach (str_split(substr($national, 0, 8)) as $digit) {
                $sum = ($product + (int) $digit) % 10;
                $product = 2 * ($sum === 0 ? 10 : $sum) % 11;
            }
            $control = (11 - $product) % 10;
            if ($number->country !== Iso::DE || $number->prefix !== 'DE'
                || $number->value() !== 'DE'.GermanVat::fake(seed: $seed, now: $now)->value()
                || Vat::fake(country: 'DE', seed: $seed, now: $now)->value() !== $number->value()
                || Vat::parse($number->value(), $now)->value() !== $number->value()
                || strlen($national) !== 9 || $national[0] === '0' || (int) $national[8] !== $control) {
                $errors[] = $seed;
            }
        } catch (Throwable $e) {
            $errors[] = [$seed, $e::class, $e->getMessage()];
        }
    }
    expect($errors)->toBe([]);
});

it('forwards the same seed and clock to every available national generator', function (): void {
    $errors = [];
    $classes = delegates();
    expect(count($classes))->toBeGreaterThanOrEqual(20);
    foreach ($classes as $country => $class) {
        foreach (['1900-01-01', '2026-06-15', '2150-06-15'] as $date) {
            $now = new DateTimeImmutable($date);
            for ($seed = 0; $seed < 20; $seed++) {
                $prefix = $country === 'GR' ? 'EL' : $country;
                $national = $class::fake(seed: $seed, now: $now)->value();
                $number = Vat::fake(country: $country, seed: $seed, now: $now);
                if ($number->value() !== $prefix.$national
                    || $number->existenceNationalNumber() !== $national
                    || $number->country->value !== $country
                    || $number->existenceCountryCode() !== $prefix
                    || $number->delegateType() !== $class
                    || Vat::parse($number->value(), $now)->value() !== $number->value()) {
                    $errors[] = [$country, $date, $seed];
                }
            }
        }
    }
    expect($errors)->toBe([]);
});

it('uses the parser country aliases and canonical Greek EL spelling', function (): void {
    foreach (delegates() as $country => $class) {
        $now = new DateTimeImmutable('2026-06-15');
        $upper = Vat::fake(country: $country, seed: 42, now: $now);
        expect(Vat::fake(country: strtolower($country), seed: 42, now: $now)->value())->toBe($upper->value());
        if ($country === 'GR') {
            foreach (['GR', 'EL', 'gr', 'el'] as $alias) {
                expect(Vat::fake(country: $alias, seed: 42, now: $now)->value())->toBe($upper->value())
                    ->and($upper->prefix)->toBe('EL');
            }
        }
    }
});

it('refuses unknown and unavailable delegates before drawing for every seed', function (): void {
    $unavailable = ['EU', 'XI', 'GB', 'ZZ', '', ' DE', 'DE ', 'DEU'];
    foreach (Registry::byKind(Kind::Vat) as $entry) {
        if ($entry['iso'] !== 'EU' && ! is_a($entry['class'], Fakeable::class, true)) {
            $unavailable[] = $entry['iso'];
            if ($entry['iso'] === 'GR') {
                $unavailable = array_merge($unavailable, ['EL', 'gr', 'el']);
            }
        }
    }
    foreach (array_unique($unavailable) as $country) {
        $messages = [];
        foreach ([0, 42, -1, PHP_INT_MIN, PHP_INT_MAX, null] as $seed) {
            mt_srand(5903);
            $expected = mt_rand();
            mt_srand(5903);
            try {
                Vat::fake(country: $country, seed: $seed);
                $messages[] = 'returned a value';
            } catch (InvalidArgumentException $e) {
                $messages[] = $e->getMessage();
            }
            expect(mt_rand())->toBe($expected);
        }
        expect(array_unique($messages))->toHaveCount(1)
            ->and($messages[0])->not->toBe('returned a value');
    }
    mt_srand();
});

it('preserves delegated refusal messages and reference clocks', function (): void {
    $now = new DateTimeImmutable('1899-12-31');
    $expected = null;
    try {
        \Stdnum\CZ\Vat::fake(seed: 42, now: $now);
    } catch (InvalidArgumentException $e) {
        $expected = $e->getMessage();
    }
    expect($expected)->not->toBeNull()
        ->and(fn () => Vat::fake(country: 'CZ', seed: 42, now: $now))->toThrow(InvalidArgumentException::class, $expected);
    // The default has no encoded date and must ignore even an extreme clock.
    expect(Vat::fake(seed: 42, now: new DateTimeImmutable('+10000-01-01'))->value())->toBe(Vat::fake(seed: 42)->value());
});

it('consumes exactly the default delegate seed when the seed is omitted', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    mt_srand(2478);
    $expected = GermanVat::fake(now: $now)->value();
    $next = mt_rand();
    mt_srand(2478);
    expect(Vat::fake(now: $now)->value())->toBe('DE'.$expected)
        ->and(mt_rand())->toBe($next);
    mt_srand();
});

it('preserves positional selectors uint32 seed normalization and RNG isolation', function (int $seed): void {
    $now = new DateTimeImmutable('2026-06-15');
    mt_srand(2389);
    $expected = mt_rand();
    mt_srand(2389);
    $number = Vat::fake('DE', $seed, $now);
    expect(Vat::fake(country: 'DE', seed: $seed & 0xFFFFFFFF, now: $now)->value())->toBe($number->value())
        ->and(mt_rand())->toBe($expected);
    mt_srand();
})->with([0, 42, -1, -4294967296, 4294967296, PHP_INT_MIN, PHP_INT_MAX]);

it('keeps country types and unsupported national options explicit', function (): void {
    expect(fn () => Vat::fake(country: Iso::DE))->toThrow(TypeError::class)
        ->and(fn () => Vat::fake(seed: '42'))->toThrow(TypeError::class)
        ->and(fn () => Vat::fake(now: new \DateTime()))->toThrow(TypeError::class)
        ->and(fn () => Vat::fake(birthDate: new DateTimeImmutable('2000-01-01')))->toThrow(Error::class)
        ->and(fn () => Vat::fake(niePrefix: 'X'))->toThrow(Error::class)
        ->and(fn () => Vat::fake(reserved: true))->toThrow(Error::class);
});
