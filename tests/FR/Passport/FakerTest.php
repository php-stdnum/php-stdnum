<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\FR\Passport;
use Stdnum\FR\PassportFormat;

beforeEach(function (): void {
    expect(class_exists(Passport::class))->toBeTrue();
});

it('generates the qualified French lexical subset from thirty two independent preimplementation anchors', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/expectations.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['faker_local_draws'])->toBe(9)->and($fixture['faker'])->toHaveCount(32);
    $leadingZero = false;
    foreach ($fixture['faker'] as $case) {
        $unexpected = null;
        $observed = null;
        try {
            $number = Passport::fake(seed: $case['seed']);
            $observed = [$number->value(), $number->compact(), $number->format(PassportFormat::Raw),
                $number->format(), (string) $number, $number->jsonSerialize(), json_encode($number, JSON_THROW_ON_ERROR),
                Passport::fake(seed: $case['seed'] & 0xFFFFFFFF)->value()];
        } catch (Throwable $error) {
            $unexpected = $error::class;
        }
        expect($case['draws_u32'])->toHaveCount(9)->and($unexpected)->toBeNull()
            ->and($case['value'])->toMatch('/\A[0-9]{2}[ABCDEFHIKLPRTVXYZ]{2}[0-9]{5}\z/D')
            ->and($observed)->toBe([$case['value'], $case['value'], $case['value'], $case['value'], $case['value'],
                $case['value'], json_encode($case['value'], JSON_THROW_ON_ERROR), $case['value']]);
        $leadingZero = $leadingZero || $case['value'][0] === '0';
    }
    expect($leadingZero)->toBeTrue();
});

it('ignores extreme and hostile clocks in timeless French synthetic generation', function (): void {
    // The independent builder freezes seed42; a hostile clock must stay unread.
    $fixture = json_decode(file_get_contents(__DIR__.'/expectations.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $anchor = array_values(array_filter($fixture['faker'], static fn (array $case): bool => $case['seed'] === 42))[0]['value'];
    $hostile = new class ('2026-11-13') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('A lexical passport Faker has no date semantics.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('A lexical passport Faker has no timestamp semantics.');
        }
    };
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('@'.PHP_INT_MIN),
        new DateTimeImmutable('@'.PHP_INT_MAX), $hostile] as $now) {
        expect(Passport::fake(seed: 42, now: $now)->value())->toBe($anchor);
    }
});

it('preserves global MT for explicit French seeds and consumes one seed draw when omitted', function (): void {
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(370017);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(370017);
        Passport::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
        mt_srand(370017);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(370017);
        $actual = Passport::fake(...$arguments)->value();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)->and($actual)->toBe(Passport::fake(seed: $seed)->value());
    }
});
