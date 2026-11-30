<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Tests\Faker\MtIdentityCard;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use ReflectionMethod;
use Stdnum\Contract\Fakeable;
use Stdnum\MT\IdentityCard;

/*
 * Independent formation, not just validator acceptance. Identità's e-ID FAQ
 * binds the first five digits to the birth registration number and final two
 * to the registration year. Civil Code, Cap. 16 arts 238-241 and 245, gives the
 * annual, progressive, consecutive birth register. Identità's letters M/L name
 * 1900..1999 and after 2000 respectively. The ambiguous year 2000 is excluded.
 * https://identita.gov.mt/identity-cards-unit/faqs/
 * https://legislation.mt/eli/cap/16/eng/pdf pp 92-94 (1 October 2026)
 * These synthetic ordinals/year/category tuples make no allocation claim.
 */
function formation(string $value, int $registrationYear): bool
{
    if (preg_match('/^\d{7}[ML]$/D', $value) !== 1
        || ! ($registrationYear >= 1900 && $registrationYear <= 1999
            || $registrationYear >= 2001 && $registrationYear <= 2099)) {
        return false;
    }

    return (int) substr($value, 0, 5) >= 1
        && (int) substr($value, 5, 2) === $registrationYear % 100
        && $value[7] === ($registrationYear < 2000 ? 'M' : 'L');
}

it('anchors Maltese ordinal year and M L categories independently', function (string $value, int $year): void {
    expect(formation($value, $year))->toBeTrue()->and(IdentityCard::check($value))->toBeNull()
        ->and(formation('00000'.substr($value, 5), $year))->toBeFalse();
})->with([
    ['0000100M', 1900], ['9999999M', 1999], ['0000101L', 2001], ['9999999L', 2099],
]);

it('exposes Malta registration-year options through Fakeable', function (): void {
    expect(is_subclass_of(IdentityCard::class, Fakeable::class))->toBeTrue();
    $parameters = (new ReflectionMethod(IdentityCard::class, 'fake'))->getParameters();
    expect(array_map(static fn ($parameter): string => $parameter->getName(), $parameters))->toBe(['registrationYear', 'seed', 'now']);
    foreach ($parameters as $parameter) {
        expect($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull();
    }
    expect(IdentityCard::fake())->toBeInstanceOf(IdentityCard::class);
});

it('checks 2000 Maltese seeds for each default historical and modern domain independently', function (): void {
    $failures = [];
    foreach ([[null, 2026], [null, 1954], [1900, 1900], [1999, 2026], [2001, 2026], [2099, 2150]] as [$year, $clockYear]) {
        $now = new DateTimeImmutable($clockYear.'-06-15');
        for ($seed = 0; $seed < 2000; $seed++) {
            $number = IdentityCard::fake(registrationYear: $year, seed: $seed, now: $now);
            $value = $number->value();
            if (! formation($value, $year ?? $clockYear)
                || IdentityCard::fake(registrationYear: $year, seed: $seed, now: $now)->value() !== $value
                || IdentityCard::parse($value)->value() !== $value) {
                $failures[] = [$year, $clockYear, $seed, $value];
            }
        }
    }
    expect($failures)->toBe([]);
});

it('preserves requested Malta registration years without inferring birth years', function (int $year): void {
    $now = new DateTimeImmutable('2150-06-15');
    foreach ([0, 42, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $value = IdentityCard::fake($year, $seed, $now)->value();
        expect(formation($value, $year))->toBeTrue()
            ->and(IdentityCard::fake(registrationYear: $year, seed: $seed, now: $now)->value())->toBe($value);
    }
})->with([1900, 1954, 1999, 2001, 2026, 2099]);

it('reaches both positive five-digit Maltese ordinal endpoints', function (): void {
    // Independent mulberry32 first-draw search, not computed by this generator.
    $now = new DateTimeImmutable('2026-06-15');
    expect(IdentityCard::fake(1999, 297865, $now)->value())->toBe('0000199M')
        ->and(IdentityCard::fake(2001, 226882, $now)->value())->toBe('9999901L');
});

it('uses the civil reference year by default and never clamps it silently', function (): void {
    $now = new DateTimeImmutable('2001-01-01 00:30:00', new DateTimeZone('Pacific/Kiritimati'));
    expect(formation(IdentityCard::fake(seed: 42, now: $now)->value(), 2001))->toBeTrue()
        ->and(formation(IdentityCard::fake(1999, 42, new DateTimeImmutable('2000-01-01'))->value(), 1999))->toBeTrue()
        ->and(formation(IdentityCard::fake(1900, 42, new DateTimeImmutable('9999-12-31'))->value(), 1900))->toBeTrue()
        ->and(IdentityCard::fake(1999, 42, new DateTimeImmutable('2001-01-01'))->value())
        ->toBe(IdentityCard::fake(1999, 42, new DateTimeImmutable('2150-12-31'))->value());
});

it('refuses impossible Malta generation requests before random seed creation', function (array $options): void {
    foreach ([null, 0, -1, PHP_INT_MAX] as $seed) {
        mt_srand(371);
        $next = mt_rand();
        mt_srand(371);
        expect(static fn () => IdentityCard::fake(...[...$options, 'seed' => $seed]))->toThrow(InvalidArgumentException::class)
            ->and(mt_rand())->toBe($next);
    }
})->with([
    [['registrationYear' => 1899]], [['registrationYear' => 2000]], [['registrationYear' => 2100]],
    [['registrationYear' => PHP_INT_MIN]], [['registrationYear' => PHP_INT_MAX]],
    [['registrationYear' => 2030, 'now' => new DateTimeImmutable('2026-06-15')]],
    [['now' => new DateTimeImmutable('1899-12-31')]],
    [['now' => new DateTimeImmutable('2000-01-01')]],
    [['now' => new DateTimeImmutable('2100-01-01')]],
    [['registrationYear' => 1999, 'now' => new DateTimeImmutable('+10000-01-01')]],
]);

it('keeps Malta seed normalization strict options and global RNG isolation', function (): void {
    $now = new DateTimeImmutable('2026-06-15');
    mt_srand(993);
    $next = mt_rand();
    mt_srand(993);
    $value = IdentityCard::fake(seed: 42, now: $now)->value();
    expect(mt_rand())->toBe($next)
        ->and(IdentityCard::fake(seed: 42 + 4294967296, now: $now)->value())->toBe($value)
        ->and(IdentityCard::fake(seed: -4294967254, now: $now)->value())->toBe($value)
        ->and(fn () => IdentityCard::fake(registrationYear: '1999'))->toThrow(\TypeError::class)
        ->and(fn () => IdentityCard::fake(birthDate: $now))->toThrow(\Error::class)
        ->and(fn () => IdentityCard::fake(category: 'G'))->toThrow(\Error::class);
});
