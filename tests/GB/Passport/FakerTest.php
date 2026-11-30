<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GB\Passport;
use Stdnum\Tests\GB\Passport\TestVectors;

beforeEach(function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
});

it('generates nine structural digits from thirty-two pre-code independent Python anchors', function (): void {
    $fixture = TestVectors::expectations();
    expect($fixture['schema_version'])->toBe(1)->and($fixture['local_draws'])->toBe(9)->and($fixture['faker'])->toHaveCount(32);
    $seenZero = false;
    foreach ($fixture['faker'] as $row) {
        expect($row['draws_u32'])->toHaveCount(9);
        $value = Passport::fake(seed: $row['seed'])->value();
        expect($value)->toBe($row['value'])->and(strlen($value))->toBe(9)->and(preg_match('/\A[0-9]{9}\z/', $value))->toBe(1)
            ->and(Passport::fake($row['seed'] & 0xFFFFFFFF)->compact())->toBe($value)
            ->and(Passport::check($value))->toBeNull()->and((string) Passport::fake($row['seed']))->toBe($value);
        $seenZero = $seenZero || $value[0] === '0';
    }
    expect($seenZero)->toBeTrue();
});

it('ignores omitted extreme and hostile clocks without inventing passport validity dates', function (): void {
    $expected = Passport::fake(seed: 42)->value();
    $hostile = new class ('2026-11-13') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('Structural passport generation must not inspect a clock.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('Structural passport generation must not inspect a timestamp.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('Structural passport generation must not normalize a clock.');
        }
    };
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'),
        new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $hostile] as $now) {
        expect(Passport::fake(seed: 42, now: $now)->value())->toBe($expected);
    }
});

it('keeps global MT state for seeded calls and consumes exactly one seed draw for unseeded generation', function (): void {
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(190465);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(190465);
        Passport::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
        mt_srand(190465);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(190465);
        $value = Passport::fake(...$arguments)->value();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)->and($value)->toBe(Passport::fake(seed: $seed)->value());
    }
});
