<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\US\Passport;

it('matches the independently authored 32 seed passport generation anchors', function (): void {
    $data = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['draws'])->toBe(9)->and($data['rows'])->toHaveCount(32)
        ->and(array_column($data['rows'], 'seed'))->toBe(range(0, 31));
    $now = new DateTimeImmutable('2026-11-13T12:00:00Z');
    $later = new DateTimeImmutable('2040-01-01T00:00:00Z');
    $values = [];
    foreach ($data['rows'] as $row) {
        $number = Passport::fake(seed: $row['seed'], now: $now);
        expect($number->value())->toBe($row['value'])
            ->and(Passport::fake(seed: $row['seed'], now: $later)->value())->toBe($row['value'])
            ->and(Passport::fake(seed: $row['seed'])->value())->toBe($row['value'])
            ->and(Passport::check($number->value()))->toBeNull()
            ->and(preg_match('/\A[A-Z][0-9]{8}\z/', $number->value()))->toBe(1);
        $values[] = $number->value();
    }
    expect(array_unique($values))->toHaveCount(32);
});

it('preserves the portable effective seed space and avoids the ambient random state for seeded generation', function (): void {
    foreach ([0, 1, 42, 2147483647, 4294967295] as $seed) {
        $expected = Passport::fake(seed: $seed)->value();
        expect(Passport::fake(seed: $seed + 4294967296)->value())->toBe($expected)
            ->and(Passport::fake(seed: $seed - 4294967296)->value())->toBe($expected);
    }
    mt_srand(123);
    $expected = mt_rand();
    mt_srand(123);
    Passport::fake(seed: 42);
    expect(mt_rand())->toBe($expected);
    expect(Passport::fake())->toBeInstanceOf(Passport::class);
});
