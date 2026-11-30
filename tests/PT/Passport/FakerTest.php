<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\PT\Passport;

it('generates Portuguese lexical numbers from independent preimplementation seed anchors', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/expectations.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['family'])->toBe('Ldddddd|LLdddddd')
        ->and($fixture['faker_local_draws'])->toBe(8)->and($fixture['faker'])->toHaveCount(32);
    foreach ($fixture['faker'] as $row) {
        $unexpected = null;
        $observed = null;
        try {
            $number = Passport::fake(seed: $row['seed']);
            $observed = [$number->value(), $number->format(), (string) $number, $number->jsonSerialize(),
                Passport::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact()];
        } catch (Throwable $error) {
            $unexpected = $error::class;
        }
        expect($row['draws_u32'])->toHaveCount(8)->and($unexpected)->toBeNull()
            ->and($observed)->toBe([$row['value'], $row['value'], $row['value'], $row['value'], $row['value']]);
    }
});

beforeEach(function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
});

it('ignores optional extreme and hostile clocks for timeless Portuguese structural generation', function (): void {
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
    };
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('@'.PHP_INT_MIN),
        new DateTimeImmutable('@'.PHP_INT_MAX), $hostile] as $now) {
        expect(Passport::fake(seed: 42, now: $now)->value())->toBe($expected);
    }
});

it('preserves global MT for seeded Portuguese generation and consumes one draw for a null seed', function (): void {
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
