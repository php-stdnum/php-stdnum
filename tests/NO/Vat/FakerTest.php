<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\NO\Organisasjonsnummer;
use Stdnum\NO\Vat;

it('constructs 2000 independently checked MVA specimens from exactly the original organisation Faker', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    $now = new DateTimeImmutable('2026-11-08T12:34:56+03:00');
    $started = hrtime(true);
    for ($seed = 0; $seed < 2000; $seed++) {
        try {
            $number = Vat::fake(seed: $seed, now: $now);
        } catch (Throwable $exception) {
            test()->fail('A structural Faker must construct a valid object; got '.$exception::class.'.');
        }
        $value = $number->value();
        expect($number)->toBeInstanceOf(Vat::class)
            ->and(preg_match('/\A[0-9]{9}MVA\z/D', $value))->toBe(1)
            ->and($value)->toBe(Organisasjonsnummer::fake(seed: $seed, now: $now)->value().'MVA')
            ->and(Vat::check($value))->toBeNull()
            ->and(Vat::parse($value)->value())->toBe($value)
            ->and(Vat::fake(seed: $seed, now: $now)->value())->toBe($value);
        // Full-nine-digit congruence, including control weight1. Does not call
        // the production helper or generate the expected value from that helper.
        $sum = (int) $value[0] * 3 + (int) $value[1] * 2 + (int) $value[2] * 7
            + (int) $value[3] * 6 + (int) $value[4] * 5 + (int) $value[5] * 4
            + (int) $value[6] * 3 + (int) $value[7] * 2 + (int) $value[8];
        expect($sum % 11)->toBe(0);
    }
    expect((hrtime(true) - $started) / 1_000_000_000)->toBeLessThan(10.0);
});

it('forwards signed and normalized seeds with identical positional and named clock semantics', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    $now = new DateTimeImmutable('1900-01-01T23:59:59-12:00');
    $future = new DateTimeImmutable('9999-12-31T00:00:00Z');
    foreach ([0, 1, 42, -1, -42, 0xFFFFFFFF, 0x100000000, 42 + 0x100000000, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $expected = Organisasjonsnummer::fake($seed, $now)->value().'MVA';
        expect(Vat::fake($seed, $now)->value())->toBe($expected)
            ->and(Vat::fake(seed: $seed, now: $now)->value())->toBe($expected)
            ->and(Vat::fake(seed: $seed)->value())->toBe($expected)
            ->and(Vat::fake(seed: $seed, now: null)->value())->toBe($expected)
            ->and(Vat::fake(seed: $seed, now: $future)->value())->toBe($expected)
            ->and(Vat::fake(seed: $seed & 0xFFFFFFFF, now: $now)->value())->toBe($expected);
    }
    $parameters = (new ReflectionMethod(Vat::class, 'fake'))->getParameters();
    expect(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['seed', 'now']);
    foreach ($parameters as $parameter) {
        expect($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull();
    }
});

it('matches underlying seeded and unseeded global RNG side effects without an extra draw', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    $now = new DateTimeImmutable('2026-11-08');
    foreach ([null, 0, 42, -42] as $seed) {
        mt_srand(17381);
        $underlying = Organisasjonsnummer::fake(seed: $seed, now: $now)->value();
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(17381);
        $marked = Vat::fake(seed: $seed, now: $now)->value();
        $actual = [mt_rand(), mt_rand(), mt_rand()];
        expect($marked)->toBe($underlying.'MVA')->and($actual)->toBe($expected);
    }
    mt_srand(2947);
    $unseeded = Organisasjonsnummer::fake()->value();
    $expected = mt_rand();
    mt_srand(2947);
    expect(Vat::fake()->value())->toBe($unseeded.'MVA')->and(mt_rand())->toBe($expected);
});

it('does not inspect an ignored supplied reference clock', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    $clock = new class ('2026-11-08') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('An undated structural Faker must not inspect the clock.');
        }
    };
    expect(Vat::fake(seed: 42, now: $clock)->value())->toBe(Organisasjonsnummer::fake(seed: 42, now: $clock)->value().'MVA');
});

it('rejects wrong Faker argument types through the existing native typed contract', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    foreach (['1', 1.0, true, [], new stdClass()] as $seed) {
        expect(static fn () => Vat::fake(seed: $seed))->toThrow(TypeError::class);
    }
    foreach (['2026-11-08', 1, false, [], new DateTime(), new stdClass()] as $clock) {
        expect(static fn () => Vat::fake(now: $clock))->toThrow(TypeError::class);
    }
    expect(static fn () => Vat::fake(registration: true))->toThrow(Error::class);
});

it('preserves the seeded Brreg organisation body and the matching MVA body', function (int $seed, string $body): void {
    // Independent Mulberry32 draws and Brreg's weights 3,2,7,6,5,4,3,2.
    expect(Organisasjonsnummer::fake(seed: $seed)->value())->toBe($body)
        ->and(Vat::fake(seed: $seed)->value())->toBe($body.'MVA');
})->with([[0, '266429207'], [1, '627073909'], [8, '156295167'], [33, '550769077']]);
