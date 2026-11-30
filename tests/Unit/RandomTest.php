<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Support\Random;

/*
 * The shared mulberry32 PRNG. Its stream is pinned by the RO CNP faker vectors,
 * so these tests guard the PUBLIC API preconditions without touching the
 * arithmetic.
 */
it('refuses an empty range instead of inventing a value', function (): void {
    // Returned $min before — a value outside the range the caller asked for.
    expect(fn () => (new Random(1))->nextInt(1, 0))->toThrow(InvalidArgumentException::class);
    expect((new Random(1))->nextInt(5, 5))->toBe(5);   // a single-value range is still fine
});

it('refuses a span that cannot fit an int instead of failing on the return type', function (): void {
    // [PHP_INT_MIN, PHP_INT_MAX] overflowed to float and died on the int return
    // type, naming neither the cause nor the limit. float also loses integer
    // precision above 2^53, so such a span cannot be drawn uniformly at all.
    expect(fn () => (new Random(1))->nextInt(PHP_INT_MIN, PHP_INT_MAX))->toThrow(InvalidArgumentException::class);
    expect(fn () => (new Random(1))->nextInt(0, PHP_INT_MAX))->toThrow(InvalidArgumentException::class);
    expect(fn () => (new Random(1))->nextInt(-1, PHP_INT_MAX))->toThrow(InvalidArgumentException::class);
    // The widest span that still fits an int is accepted, so the guard is a
    // boundary and not a blanket refusal of large ranges.
    expect(fn () => (new Random(1))->nextInt(PHP_INT_MIN, -2))->not->toThrow(InvalidArgumentException::class);
});

it('draws both endpoints of a two-value range with large positive bounds', function (): void {
    $lower = intdiv(PHP_INT_MAX, 2);
    $upper = $lower + 1;
    $rng = new Random(42);

    // The first two Portability and shared primitives seed-42 fractions are 0.60110… and 0.44829….
    try {
        $draws = [$rng->nextInt($lower, $upper), $rng->nextInt($lower, $upper)];
    } catch (InvalidArgumentException $error) {
        $this->fail('A span of two is representable: '.$error->getMessage());
    }

    expect($draws)->toBe([$upper, $lower]);
});

it('preserves the narrow integer seed vectors', function (): void {
    expect((new Random(42))->nextInt(0, 999))->toBe(601)
        ->and((new Random(1))->nextInt(0, 1))->toBe(1);
});

it('replays the wide integer reference sequence with signed seed aliases', function (): void {
    // Independent integer vectors from the fixed eight-byte XXH64 specification (Portability and shared primitives).
    foreach ([42, 42 - 4_294_967_296, 42 + 4_294_967_296] as $seed) {
        $rng = new Random($seed);
        $sequence = [];
        for ($i = 0; $i < 4; $i++) {
            $sequence[] = $rng->nextInt(0, 8_589_934_591);
        }
        expect($sequence)->toBe([2_814_318_580, 311_029_172, 4_559_391_797, 246_104_624]);
    }
    expect((new Random(1))->nextInt(0, 4_294_967_296))->toBe(532_898_028)
        ->and((new Random(-1))->nextInt(PHP_INT_MIN, -2))->toBe(-734_543_817_572_136_117)
        ->and((new Random(27))->nextInt(1, PHP_INT_MAX))->toBe(2_301_785_119_482_169_640);

    // When the span divides PHP_INT_MAX, only the very last 63-bit word is rejected.
    // Seed 3 starts at word 8,365,852,769,785,329,763 in the eight-byte XXH64 reference.
    expect((new Random(3))->nextInt(0, intdiv(PHP_INT_MAX, 7) - 1))->toBe(460_105_309_624_093_357);
});

it('keeps the narrow stream in phase after a wide draw rejects four candidates', function (): void {
    $rng = new Random(0);
    $legacy = new Random(0);
    expect($rng->nextInt(-4_611_686_018_427_387_904, 0))->toBe(-3_490_729_129_750_839_404);
    $legacy->nextFloat();
    expect($rng->nextFloat())->toBe($legacy->nextFloat())
        ->and($rng->nextInt(0, 4_294_967_295))->toBe((int) ($legacy->nextFloat() * 4_294_967_296))
        ->and($rng->nextInt(-4_611_686_018_427_387_904, 0))->toBe(-1_073_722_028_680_257_785);
    $legacy->nextFloat();
    expect($rng->nextInt(0, 999))->toBe($legacy->nextInt(0, 999));
});

it('accepts the last full bucket and rejects the first residue outside it', function (): void {
    // Inverse XXH64 reference vectors place the counter at otherwise impractical public stream positions.
    $position = new ReflectionProperty(Random::class, 'wideCounter');
    $rng = new Random(0);
    foreach ([
        [8_324_200_763_023_381_305, -4_611_686_018_427_387_904],
        [6_220_102_112_457_522_160, 0],
        [1_845_095_737_923_326_030, -1_015_562_268_060_036_505],
        [3_889_933_665_186_766_724, -3_030_236_644_282_773_654],
    ] as [$counter, $expected]) {
        $position->setValue($rng, $counter);
        expect($rng->nextInt(-4_611_686_018_427_387_904, 0))->toBe($expected);
    }
    $position->setValue($rng, PHP_INT_MAX);
    expect($rng->nextInt(0, 8_589_934_591))->toBe(7_234_394_516)
        ->and($rng->nextInt(0, 8_589_934_591))->toBe(3_493_469_452);
    $position->setValue($rng, -1);
    expect($rng->nextInt(0, 8_589_934_591))->toBe(7_372_785_353)
        ->and($rng->nextInt(0, 8_589_934_591))->toBe(7_698_324_411);

    // The eight-byte XXH64 reference maps this counter to word 1, the second possible offset.
    $position->setValue($rng, -5_283_325_812_965_562_209);
    expect($rng->nextInt(0, 8_589_934_591))->toBe(1);
});
