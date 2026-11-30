<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CH\Uid;
use Stdnum\CH\Vat;

it('constructs 2000 marked Swiss VAT specimens with independent full weighted checksum and unchanged UID cores', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    expect(method_exists(Vat::class, 'fake'))->toBeTrue();
    $now = new DateTimeImmutable('2026-11-08T12:34:56+03:00');
    $started = hrtime(true);
    $residues = [];
    for ($seed = 0; $seed < 2000; $seed++) {
        try {
            $number = Vat::fake(seed: $seed, now: $now);
        } catch (Throwable $exception) {
            test()->fail('Structural Swiss VAT construction failed with '.$exception::class.'.');
        }
        $value = $number->value();
        expect($number)->toBeInstanceOf(Vat::class)
            ->and(preg_match('/\ACHE[1-9][0-9]{8}MWST\z/D', $value))->toBe(1)
            ->and($value)->toBe(Uid::fake(seed: $seed, now: $now)->value().'MWST')
            ->and(Vat::check($value))->toBeNull()
            ->and(Vat::parse($value)->value())->toBe($value)
            ->and(Vat::fake(seed: $seed, now: $now)->value())->toBe($value);
        // Independent full-nine-position scalar product, control weight one.
        $bodySum = (int) $value[3] * 5 + (int) $value[4] * 4 + (int) $value[5] * 3
            + (int) $value[6] * 2 + (int) $value[7] * 7 + (int) $value[8] * 6
            + (int) $value[9] * 5 + (int) $value[10] * 4;
        expect(($bodySum + (int) $value[11]) % 11)->toBe(0)->and($bodySum % 11)->not->toBe(1);
        $residues[$bodySum % 11] = true;
    }
    ksort($residues);
    expect(array_keys($residues))->toBe([0, 2, 3, 4, 5, 6, 7, 8, 9, 10]);
    expect((hrtime(true) - $started) / 1_000_000_000)->toBeLessThan(10.0);
});

it('forwards signed normalized Swiss VAT seeds and optional clocks exactly to the existing UID Faker', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    expect(method_exists(Vat::class, 'fake'))->toBeTrue();
    $past = new DateTimeImmutable('1900-01-01T23:59:59-12:00');
    $future = new DateTimeImmutable('9999-12-31T00:00:00Z');
    foreach ([0, 1, 42, -1, -42, 0xFFFFFFFF, 0x100000000, 42 + 0x100000000, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $expected = Uid::fake($seed, $past)->value().'MWST';
        expect(Vat::fake($seed, $past)->value())->toBe($expected)
            ->and(Vat::fake(seed: $seed, now: $past)->value())->toBe($expected)
            ->and(Vat::fake(seed: $seed)->value())->toBe($expected)
            ->and(Vat::fake(seed: $seed, now: null)->value())->toBe($expected)
            ->and(Vat::fake(seed: $seed, now: $future)->value())->toBe($expected)
            ->and(Vat::fake(seed: $seed & 0xFFFFFFFF, now: $past)->value())->toBe($expected);
    }
    $parameters = (new ReflectionMethod(Vat::class, 'fake'))->getParameters();
    expect(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['seed', 'now']);
    foreach ($parameters as $parameter) {
        expect($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull();
    }
});

it('preserves exactly the UID seeded and omitted-seed global RNG effects without an extra draw', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    expect(method_exists(Vat::class, 'fake'))->toBeTrue();
    $now = new DateTimeImmutable('2026-11-08');
    foreach ([null, 0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(17381);
        $underlying = Uid::fake(seed: $seed, now: $now)->value();
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(17381);
        $marked = Vat::fake(seed: $seed, now: $now)->value();
        expect($marked)->toBe($underlying.'MWST')->and([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    mt_srand(2947);
    $underlying = Uid::fake()->value();
    $expected = [mt_rand(), mt_rand()];
    mt_srand(2947);
    expect(Vat::fake()->value())->toBe($underlying.'MWST')->and([mt_rand(), mt_rand()])->toBe($expected);
});

it('does not inspect a supplied ignored Swiss VAT reference clock', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    expect(method_exists(Vat::class, 'fake'))->toBeTrue();
    $clock = new class ('2026-11-08') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('An undated structural VAT Faker must not inspect its clock.');
        }
    };
    try {
        $value = Vat::fake(seed: 42, now: $clock)->value();
    } catch (Throwable $exception) {
        test()->fail('An ignored Swiss VAT clock was inspected: '.$exception::class.'.');
    }
    expect($value)->toBe(Uid::fake(seed: 42, now: $clock)->value().'MWST');
});

it('refuses wrong Swiss VAT Faker argument types and undeclared status options', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    expect(method_exists(Vat::class, 'fake'))->toBeTrue();
    foreach (['1', 1.0, true, [], new stdClass()] as $seed) {
        expect(static fn () => Vat::fake(seed: $seed))->toThrow(TypeError::class);
    }
    foreach (['2026-11-08', 1, false, [], new DateTime(), new stdClass()] as $clock) {
        expect(static fn () => Vat::fake(now: $clock))->toThrow(TypeError::class);
    }
    expect(static fn () => Vat::fake(registered: true))->toThrow(Error::class);
});
