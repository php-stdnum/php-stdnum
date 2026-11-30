<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Faker;

use DateTimeImmutable;
use Error;
use Stdnum\Contract\Fakeable;
use Stdnum\LV\PersonasKods;
use Stdnum\LV\PersonasKodsFormat;
use TypeError;

/*
 * Source-first: Fizisko personu registra likums6(2), current29April2026 text:
 * eleven digits, first3, second2..9, every remaining digit0..9 random.
 * https://likumi.lv/ta/id/296185-fizisko-personu-registra-likums
 * There is no date, sex or control digit in this form. Values here are synthetic.
 */

it('declares only seed and ignored now for modern Latvian random personal codes', function (): void {
    expect(is_subclass_of(PersonasKods::class, Fakeable::class))->toBeTrue();
    expect(array_map(static fn ($p): string => $p->getName(), (new \ReflectionMethod(PersonasKods::class, 'fake'))->getParameters()))->toBe(['seed', 'now'])
        ->and((string) PersonasKods::fake())->toMatch('/^3[2-9][0-9]{9}$/D')
        ->and((string) PersonasKods::fake(42))->toBe((string) PersonasKods::fake(seed: 42));
});

it('independently verifies 2000 modern Latvian seeds and the whole random digit domain', function (): void {
    $failures = $prefixes = $last = $leadingZeros = $payloadDigits = [];
    foreach (range(0, 1999) as $seed) {
        try {
            $number = PersonasKods::fake(seed: $seed);
            $value = $number->value();
            $prefixes[$value[1]] = true;
            $last[$value[10]] = true;
            foreach (range(2, 10) as $position) {
                $payloadDigits[$position][(int) $value[$position]] = true;
            }
            if ($value[2] === '0') {
                $leadingZeros[] = $seed;
            }
            if (preg_match('/^3[2-9][0-9]{9}$/D', $value) !== 1
                || PersonasKods::fake(seed: $seed)->value() !== $value
                || PersonasKods::parse($value)->value() !== $value
                || PersonasKods::parse($number->format(PersonasKodsFormat::Separated))->value() !== $value
                || $number->corroborations() !== [] || $number->compact() !== $value
                || $number->jsonSerialize() !== $value || (string) $number !== $value) {
                $failures[] = $seed;
            }
        } catch (\Throwable $error) {
            $failures[] = [$seed, $error::class];
        }
    }
    expect($failures)->toBe([])->and($prefixes)->toHaveCount(8)
        ->and($last)->toHaveCount(10)->and($leadingZeros)->not->toBe([]);
    foreach ($payloadDigits as $digits) {
        $seen = array_keys($digits);
        sort($seen);
        expect($seen)->toBe(range(0, 9));
    }
});

it('accepts every possible last digit of a generated modern Latvian body without a checksum', function (): void {
    foreach (range(0, 49) as $seed) {
        $body = substr(PersonasKods::fake(seed: $seed)->value(), 0, 10);
        foreach (range(0, 9) as $digit) {
            $number = PersonasKods::parse($body.$digit);
            expect($number->corroborations())->toBe([])->and($number->value())->toBe($body.$digit);
        }
    }
});

it('ignores even pre2017 and extreme Latvian clocks rather than inventing a birth or allocation date', function (): void {
    $today = new DateTimeImmutable('2026-06-15');
    foreach ([PHP_INT_MIN, -1, 0, 42, PHP_INT_MAX] as $seed) {
        $expected = PersonasKods::fake(seed: $seed)->value();
        foreach ([new DateTimeImmutable('0001-01-01'), new DateTimeImmutable('2017-06-30'), new DateTimeImmutable('2017-07-01'), $today->setDate(10000, 1, 1), $today->setDate(PHP_INT_MIN, 1, 1)] as $now) {
            expect(PersonasKods::fake(seed: $seed, now: $now)->value())->toBe($expected);
        }
    }
    expect(PersonasKods::fake(seed: -1)->value())->toBe(PersonasKods::fake(seed: 4_294_967_295)->value())
        ->and(PersonasKods::fake(seed: 42)->value())->toBe(PersonasKods::fake(seed: 4_294_967_338)->value());
});

it('rejects unsupported Latvian semantics and strict arguments before a random draw', function (): void {
    foreach ([
        [static fn () => PersonasKods::fake(birthDate: new DateTimeImmutable('2000-01-01')), Error::class],
        [static fn () => PersonasKods::fake(sex: 'male'), Error::class],
        [static fn () => PersonasKods::fake(legacy: true), Error::class],
        [static fn () => PersonasKods::fake(reserved: true), Error::class],
        [static fn () => PersonasKods::fake(seed: '42'), TypeError::class],
        [static fn () => PersonasKods::fake(now: '2026-06-15'), TypeError::class],
    ] as [$call, $exception]) {
        mt_srand(654);
        $next = mt_rand();
        mt_srand(654);
        try {
            expect($call)->toThrow($exception)->and(mt_rand())->toBe($next);
        } finally {
            mt_srand();
        }
    }
});

it('keeps seeded Latvian generation independent of the global RNG', function (): void {
    mt_srand(876);
    $next = mt_rand();
    mt_srand(876);
    try {
        PersonasKods::fake(seed: 42);
        expect(mt_rand())->toBe($next);
    } finally {
        mt_srand();
    }
});

it('reproduces modern Latvian codes from the seeded prefix and payload draws', function (): void {
    // Independent mulberry32 draws, including a payload with a leading zero.
    expect(PersonasKods::fake(seed: 7)->compact())->toBe('32061958257')
        ->and(PersonasKods::fake(seed: 9)->compact())->toBe('33851210796');
});
