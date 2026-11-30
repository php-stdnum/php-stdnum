<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GB\Utr;
use Stdnum\Support\Random;
use Stdnum\Tests\GB\Utr\TestVectors;

it('constructs the exact structural UTR equation for two thousand deterministic seeds in bounded work', function (): void {
    expect(class_exists(Utr::class))->toBeTrue();
    $now = new DateTimeImmutable('2026-11-08T10:00:00+00:00');
    $remainders = [];
    foreach (range(0, 1999) as $seed) {
        $number = Utr::fake(seed: $seed, now: $now);
        $value = $number->value();
        expect(is_string($value))->toBeTrue()->and(strlen($value))->toBe(10)->and(preg_match('/\A[0-9]{10}\z/', $value))->toBe(1);
        $body = substr($value, 1);
        $remainders[TestVectors::sum($body) % 11] = true;
        expect($value[0])->toBe(TestVectors::control($body))->and(Utr::parse($value)->value())->toBe($value)
            ->and(Utr::check($value))->toBeNull()->and(Utr::fake(seed: $seed, now: $now)->value())->toBe($value);
        // Existing PRNG checks call policy; the independent expanded equation
        // above checks formation without calling the production checksum helper.
        $expectedBody = sprintf('%09d', (new Random($seed))->nextInt(0, 999_999_999));
        expect($body)->toBe($expectedBody);
    }
    ksort($remainders);
    expect(array_keys($remainders))->toBe(range(0, 10));
});

it('uses named positional normalized and extreme UTR Faker seeds without changing body zeros', function (): void {
    expect(class_exists(Utr::class))->toBeTrue();
    $now = new DateTimeImmutable('2026-11-08T10:00:00+00:00');
    foreach ([0, 1, 42, -1, -42, 0xFFFFFFFF, 0x100000000, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $named = Utr::fake(seed: $seed, now: $now)->value();
        $body = sprintf('%09d', (new Random($seed))->nextInt(0, 999_999_999));
        expect(Utr::fake($seed, $now)->value())->toBe($named)
            ->and(Utr::fake(seed: $seed & 0xFFFFFFFF, now: $now)->value())->toBe($named)
            ->and($named)->toBe(TestVectors::control($body).$body);
    }
    // mulberry32 seed42 gives body601103751:36+0+8+9+0+15+28+15+2=113, r3 =>8.
    expect(Utr::fake(seed: 42)->value())->toBe('8601103751');
});

it('ignores omitted explicit and extreme clocks for structural UTR generation', function (): void {
    expect(class_exists(Utr::class))->toBeTrue();
    $expected = Utr::fake(seed: 42)->value();
    foreach ([null, new DateTimeImmutable('1900-01-01T00:00:00Z'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX)] as $now) {
        expect(Utr::fake(seed: 42, now: $now)->value())->toBe($expected);
    }
    $ignored = new class ('2026-11-08') extends DateTimeImmutable {
        public int $inspections = 0;

        public function format(string $format): string
        {
            $this->inspections++;

            return parent::format($format);
        }

        public function getTimestamp(): int
        {
            $this->inspections++;

            return parent::getTimestamp();
        }
    };
    expect(Utr::fake(seed: 42, now: $ignored)->value())->toBe($expected)->and($ignored->inspections)->toBe(0);
});

it('preserves global RNG for seeded UTR calls and consumes exactly one seed draw when unseeded', function (): void {
    expect(class_exists(Utr::class))->toBeTrue();
    mt_srand(628341);
    $expectedFirst = mt_rand();
    $expectedSecond = mt_rand();
    mt_srand(628341);
    Utr::fake(seed: 42);
    expect(mt_rand())->toBe($expectedFirst)->and(mt_rand())->toBe($expectedSecond);
    mt_srand(628341);
    $chosenSeed = mt_rand(0, 0x7FFFFFFF);
    $expectedNext = mt_rand();
    mt_srand(628341);
    $unseeded = Utr::fake();
    expect($unseeded->value())->toBe(Utr::fake(seed: $chosenSeed)->value())->and(mt_rand())->toBe($expectedNext);
});
