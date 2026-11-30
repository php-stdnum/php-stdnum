<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Algorithm\Luhn;
use Stdnum\Contract\Fakeable;
use Stdnum\IT\PartitaIva\PartitaIva;
use Stdnum\Tests\IT\PartitaIva\TestVectors;

it('advertises the Fakeable capability', function (): void {
    expect(new PartitaIva('70000000011'))->toBeInstanceOf(Fakeable::class);
});

it('fake() always produces a valid Partita IVA', function (int $seed): void {
    $iva = PartitaIva::fake(seed: $seed);

    expect(PartitaIva::isValid($iva->value))->toBeTrue()
        ->and(Luhn::isValid($iva->value))->toBeTrue()
        ->and(strlen($iva->value))->toBe(11);
})->with(range(1, 50));

it('fake() is deterministic for a fixed seed', function (): void {
    expect(PartitaIva::fake(seed: 42)->value)
        ->toBe(PartitaIva::fake(seed: 42)->value);
});

it('fake(seed:) reproduces the documented vectors', function (int $seed, string $expected): void {
    expect(PartitaIva::fake(seed: $seed)->value)->toBe($expected);
})->with([
    [42, TestVectors::FAKER_SEED_42],
    [123, TestVectors::FAKER_SEED_123],
    [1, TestVectors::FAKER_SEED_1],
]);

it('unseeded fake() yields a valid Partita IVA', function (): void {
    expect(PartitaIva::isValid(PartitaIva::fake()->value))->toBeTrue();
});

it('accepts now like every Fakeable type, and ignores it: a Partita IVA encodes no date (Deterministic generation and time)', function (int $seed): void {
    $utc = new DateTimeZone('UTC');

    expect(PartitaIva::fake(seed: $seed, now: new DateTimeImmutable('2026-06-15', $utc))->value)->toBe(PartitaIva::fake(seed: $seed)->value)
        ->and(PartitaIva::fake(seed: $seed, now: new DateTimeImmutable('1901-01-01', $utc))->value)->toBe(PartitaIva::fake(seed: $seed)->value)
        ->and(PartitaIva::fake(seed: $seed, now: null)->value)->toBe(PartitaIva::fake(seed: $seed)->value);
})->with([1, 42, 123, 24680]);

it('still takes the seed as its first positional argument', function (): void {
    expect(PartitaIva::fake(42)->value)->toBe(TestVectors::FAKER_SEED_42)
        ->and(PartitaIva::fake(42, new DateTimeImmutable('2026-06-15'))->value)->toBe(TestVectors::FAKER_SEED_42);
});
