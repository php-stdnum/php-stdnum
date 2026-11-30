<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GB\CompanyNumber;
use Stdnum\Support\Random;

it('generates the bounded leading-zero eight-digit representation for two thousand deterministic seeds', function (): void {
    expect(class_exists(CompanyNumber::class))->toBeTrue();
    $now = new DateTimeImmutable('2026-11-08T10:00:00+00:00');
    foreach (range(0, 1999) as $seed) {
        $number = CompanyNumber::fake(seed: $seed, now: $now);
        $value = $number->value();
        expect(is_string($value))->toBeTrue()->and(strlen($value))->toBe(8)->and(preg_match('/\A0[0-9]{7}\z/', $value))->toBe(1)
            ->and(CompanyNumber::parse($value)->value())->toBe($value)->and(CompanyNumber::check($value))->toBeNull()
            ->and(CompanyNumber::fake(seed: $seed, now: $now)->value())->toBe($value);
        // Existing shared RNG is an independent mechanism oracle for the new
        // generator's chosen single draw, not a source of formation expectations.
        $expected = sprintf('%08d', (new Random($seed))->nextInt(0, 9_999_999));
        expect($value)->toBe($expected);
    }
});

it('uses named positional normalized and extreme company Faker seeds identically', function (): void {
    expect(class_exists(CompanyNumber::class))->toBeTrue();
    $now = new DateTimeImmutable('2026-11-08T10:00:00+00:00');
    foreach ([0, 1, 42, -1, -42, 0xFFFFFFFF, 0x100000000, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $named = CompanyNumber::fake(seed: $seed, now: $now)->value();
        expect(CompanyNumber::fake($seed, $now)->value())->toBe($named)
            ->and(CompanyNumber::fake(seed: $seed & 0xFFFFFFFF, now: $now)->value())->toBe($named)
            ->and($named)->toBe(sprintf('%08d', (new Random($seed))->nextInt(0, 9_999_999)));
    }
});

it('ignores omitted explicit and extreme reference clocks for structural company generation', function (): void {
    expect(class_exists(CompanyNumber::class))->toBeTrue();
    $expected = CompanyNumber::fake(seed: 42)->value();
    foreach ([null, new DateTimeImmutable('1900-01-01T00:00:00Z'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX)] as $now) {
        expect(CompanyNumber::fake(seed: 42, now: $now)->value())->toBe($expected);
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
    expect(CompanyNumber::fake(seed: 42, now: $ignored)->value())->toBe($expected)->and($ignored->inspections)->toBe(0);
});

it('preserves the global RNG for seeded company calls and consumes one seed draw when unseeded', function (): void {
    expect(class_exists(CompanyNumber::class))->toBeTrue();
    mt_srand(731246);
    $expectedFirst = mt_rand();
    $expectedSecond = mt_rand();
    mt_srand(731246);
    CompanyNumber::fake(seed: 42);
    expect(mt_rand())->toBe($expectedFirst)->and(mt_rand())->toBe($expectedSecond);
    mt_srand(731246);
    $chosenSeed = mt_rand(0, 0x7FFFFFFF);
    $expectedNext = mt_rand();
    mt_srand(731246);
    $unseeded = CompanyNumber::fake();
    expect($unseeded->value())->toBe(CompanyNumber::fake(seed: $chosenSeed)->value())->and(mt_rand())->toBe($expectedNext);
});
