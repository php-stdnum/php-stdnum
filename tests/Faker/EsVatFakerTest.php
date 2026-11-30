<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Faker;

use DateTimeImmutable;
use Error;
use InvalidArgumentException;
use ReflectionMethod;
use Stdnum\Contract\Fakeable;
use Stdnum\ES\Vat;
use Stdnum\EU\Vat as EuVat;
use Throwable;
use TypeError;

/* RD1065/2007 arts19,20,25 attach DNI/NIE to NIF then ES+NIF to VAT.
 * The Interior control table is the independent arithmetic source:
 * https://www.interior.gob.es/opencms/es/servicios-al-ciudadano/tramites-y-gestiones/dni/calculo-del-digito-de-control-del-nif-nie/
 * These synthetic vectors precede the Faker. */
function esVatFakerSpec(string $value): bool
{
    $prefix = $value[0];
    $body = substr($value, 0, 8);
    if (str_contains('XYZ', $prefix)) {
        $body = match ($prefix) {
            'X' => '0', 'Y' => '1', 'Z' => '2'
        }.substr($body, 1);
    }
    if (strlen($value) !== 9 || ! ctype_digit($body)) {
        return false;
    }
    $r = 0;
    foreach (str_split($body) as $d) {
        $r = (10 * $r + (int) $d) % 23;
    }

    return $value[8] === ['T', 'R', 'W', 'A', 'G', 'M', 'Y', 'F', 'P', 'D', 'X', 'B', 'N', 'J', 'Z', 'S', 'Q', 'V', 'H', 'L', 'C', 'K', 'E'][$r];
}

it('pins independently constructed Spanish personal VAT formations', function (string $v): void {
    expect(esVatFakerSpec($v))->toBeTrue()->and(Vat::parse($v)->value())->toBe($v)
        ->and(Vat::parse('ES'.$v)->isNaturalPerson)->toBeTrue()
        ->and(EuVat::parse('ES'.$v)->existenceNationalNumber())->toBe($v);
})->with(['00000000T', '99999999R', 'X0000000T', 'X9999999J', 'Y0000000Z', 'Y9999999G', 'Z0000000M', 'Z9999999H']);

it('exposes a DNI default and the same explicit NIE selector as the national DNI Faker', function (): void {
    expect(is_subclass_of(Vat::class, Fakeable::class))->toBeTrue();
    expect(array_map(static fn ($p): string => $p->getName(), (new ReflectionMethod(Vat::class, 'fake'))->getParameters()))->toBe(['seed', 'now', 'niePrefix']);
    expect(Vat::fake()->value())->toMatch('/^[0-9]{8}[A-Z]$/D')
        ->and(Vat::fake(seed: 42)->value())->toBe(Vat::fake(seed: 42, niePrefix: null)->value());
});

it('independently checks all Spanish personal VAT branches across 2000 seeds each', function (?string $prefix): void {
    $errors = $controls = $digits = [];
    foreach (range(0, 1999) as $seed) {
        try {
            $number = Vat::fake(seed: $seed, niePrefix: $prefix);
            $v = $number->value();
            if (! esVatFakerSpec($v) || ! $number->isNaturalPerson
                || ($prefix !== null && $v[0] !== $prefix) || ($prefix === null && ! ctype_digit($v[0]))
                || Vat::fake(seed: $seed, niePrefix: $prefix)->value() !== $v
                || Vat::fromNationalNumber($v)->value() !== $v
                || Vat::parse('ES'.$v)->value() !== $v
                || EuVat::parse('ES'.$v)->existenceNationalNumber() !== $v) {
                $errors[] = $seed;
            }
            $controls[$v[8]] = true;
            $digits[$v[$prefix === null ? 0 : 1]] = true;
        } catch (Throwable $e) {
            $errors[] = [$seed, $e::class];
        }
    }
    expect($errors)->toBe([])->and($controls)->toHaveCount(23)->and($digits)->toHaveCount(10);
})->with([null, 'X', 'Y', 'Z']);

it('keeps Spanish VAT seeds, civil-clock independence and RNG state stable', function (int $seed): void {
    foreach ([null, 'X', 'Y', 'Z'] as $prefix) {
        mt_srand(159);
        $expected = mt_rand();
        mt_srand(159);
        $v = Vat::fake($seed, new DateTimeImmutable('-10000-01-01'), $prefix)->value();
        expect(Vat::fake(seed: $seed, now: new DateTimeImmutable('+10000-01-01'), niePrefix: $prefix)->value())->toBe($v)
            ->and(Vat::fake(seed: $seed & 0xFFFFFFFF, niePrefix: $prefix)->value())->toBe($v)
            ->and(mt_rand())->toBe($expected);
    }
})->with([0, 42, -1, -4294967296, 4294967296, PHP_INT_MIN, PHP_INT_MAX]);

it('refuses invalid Spanish selectors before drawing for every seed', function (string $prefix): void {
    foreach ([null, 0, 42, -1, PHP_INT_MAX] as $seed) {
        mt_srand(159);
        $expected = mt_rand();
        mt_srand(159);
        expect(fn () => Vat::fake(seed: $seed, niePrefix: $prefix))->toThrow(InvalidArgumentException::class)
            ->and(mt_rand())->toBe($expected);
    }
})->with(['', 'x', ' X', 'K', 'L', 'M', 'XX', '0']);

it('preserves Spanish VAT strict types and rejects competing branch options', function (): void {
    expect(fn () => Vat::fake(seed: '42'))->toThrow(TypeError::class)
        ->and(fn () => Vat::fake(now: '2026-01-01'))->toThrow(TypeError::class)
        ->and(fn () => Vat::fake(niePrefix: 1))->toThrow(TypeError::class)
        ->and(fn () => Vat::fake(kind: 'company'))->toThrow(Error::class)
        ->and(fn () => Vat::fake(country: 'ES'))->toThrow(Error::class)
        ->and(fn () => Vat::fake(reserved: true))->toThrow(Error::class);
});
