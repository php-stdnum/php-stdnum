<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GB\Vat;
use Stdnum\Support\Random;

it('constructs complete MOD97 arithmetic in the qualified seven-digit subset for two thousand seeds', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    $now = new DateTimeImmutable('2026-11-08T10:00:00+00:00');
    foreach (range(0, 1999) as $seed) {
        $number = Vat::fake(seed: $seed, now: $now);
        $canonical = $number->value();
        expect(strlen($canonical))->toBe(11)->and(preg_match('/\AGB[2-8][0-9]{8}\z/D', $canonical))->toBe(1);
        $body = substr($canonical, 2, 7);
        expect((int) $body)->toBeGreaterThanOrEqual(2_000_000)->toBeLessThanOrEqual(8_999_999);
        $sum = 8 * (int) $body[0] + 7 * (int) $body[1] + 6 * (int) $body[2]
            + 5 * (int) $body[3] + 4 * (int) $body[4] + 3 * (int) $body[5] + 2 * (int) $body[6];
        $control = (int) substr($canonical, 9, 2);
        expect(($sum + $control) % 97)->toBe(0)->and($control)->toBe((97 - $sum % 97) % 97)
            ->and(Vat::parse($canonical)->value())->toBe($canonical)->and(Vat::check($canonical))->toBeNull()
            ->and(Vat::fake(seed: $seed, now: $now)->value())->toBe($canonical);
        // Existing RNG is the independent mechanism witness for one bounded draw,
        // while arithmetic expectations above come directly from the publication.
        expect($body)->toBe((string) (new Random($seed))->nextInt(2_000_000, 8_999_999));
    }
});

it('honors named positional normalized and extreme GB VAT structural Faker seeds', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    $now = new DateTimeImmutable('2026-11-08T10:00:00+00:00');
    foreach ([0, 1, 42, -1, -42, 0xFFFFFFFF, 0x100000000, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $named = Vat::fake(seed: $seed, now: $now)->value();
        expect(Vat::fake($seed, $now)->value())->toBe($named)
            ->and(Vat::fake(seed: $seed & 0xFFFFFFFF, now: $now)->value())->toBe($named)
            ->and(substr($named, 2, 7))->toBe((string) (new Random($seed))->nextInt(2_000_000, 8_999_999));
    }
});

it('ignores omitted explicit and extreme clocks without inspecting them for GB VAT generation', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    $expected = Vat::fake(seed: 42)->value();
    foreach ([null, new DateTimeImmutable('1900-01-01T00:00:00Z'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX)] as $now) {
        expect(Vat::fake(seed: 42, now: $now)->value())->toBe($expected);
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
    expect(Vat::fake(seed: 42, now: $ignored)->value())->toBe($expected)->and($ignored->inspections)->toBe(0);
});

it('preserves global RNG for seeded GB VAT calls and takes exactly one unseeded seed draw', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    mt_srand(731246);
    $expectedFirst = mt_rand();
    $expectedSecond = mt_rand();
    mt_srand(731246);
    Vat::fake(seed: 42);
    expect(mt_rand())->toBe($expectedFirst)->and(mt_rand())->toBe($expectedSecond);
    mt_srand(731246);
    $chosenSeed = mt_rand(0, 0x7FFFFFFF);
    $expectedNext = mt_rand();
    mt_srand(731246);
    $unseeded = Vat::fake();
    expect($unseeded->value())->toBe(Vat::fake(seed: $chosenSeed)->value())->and(mt_rand())->toBe($expectedNext);
});
