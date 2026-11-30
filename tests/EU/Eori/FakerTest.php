<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\EU\Eori;
use Stdnum\Support\Fake;

it('constructs EORI ordinary GB and XI subsets from independent twelve draw seed vectors', function (): void {
    expect(method_exists(Eori::class, 'fake'))->toBeTrue();
    $fixture = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, 512, JSON_THROW_ON_ERROR);
    expect($fixture['rows'])->toHaveCount(2009)->and($fixture['draws_per_value'])->toBe(12);
    foreach ($fixture['rows'] as $row) {
        foreach (['GB', 'XI'] as $prefix) {
            $raw = $prefix.$row['body'];
            $value = Eori::fake(prefix: $prefix, seed: $row['seed']);
            expect($value)->toBeInstanceOf(Fakeable::class)->and($value->compact())->toBe($raw)
                ->and(Eori::check($raw))->toBeNull()->and(strlen($raw))->toBe(14);
        }
        expect(Eori::fake(seed: $row['seed'])->compact())->toBe('GB'.$row['body']);
    }
});

it('uses exactly twelve local EORI draws without touching explicit seed global MT', function (): void {
    expect(method_exists(Eori::class, 'fake'))->toBeTrue();
    foreach (['GB', 'XI'] as $prefix) {
        $rng = Fake::rng(42);
        $expected = $prefix;
        for ($i = 0; $i < 12; $i++) {
            $expected .= (string) $rng->nextInt(0, 9);
        }
        mt_srand(7812);
        $expectedNext = mt_rand();
        mt_srand(7812);
        expect(Eori::fake(prefix: $prefix, seed: 42)->compact())->toBe($expected)
            ->and(mt_rand())->toBe($expectedNext)
            ->and(Eori::fake(prefix: $prefix, seed: 42 + 4294967296)->compact())->toBe($expected);
    }
});

it('takes one global draw for null EORI seed and ignores the supplied clock', function (): void {
    expect(method_exists(Eori::class, 'fake'))->toBeTrue();
    mt_srand(7439);
    $seed = mt_rand(0, 0x7fffffff);
    $expectedNext = mt_rand();
    $expected = Eori::fake(seed: $seed)->compact();
    mt_srand(7439);
    expect(Eori::fake()->compact())->toBe($expected)->and(mt_rand())->toBe($expectedNext);
    $hostileClock = new class ('2031-02-03') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('EORI must not inspect a clock.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('EORI must not inspect a clock.');
        }
    };
    expect(Eori::fake(seed: 42, now: $hostileClock)->compact())->toBe(Eori::fake(seed: 42)->compact());
});

it('refuses unqualified EORI issuing selectors before any global randomness', function (): void {
    expect(method_exists(Eori::class, 'fake'))->toBeTrue();
    foreach (['', 'DE', 'RO', 'EU', 'EL', 'UK', 'US', 'GB123', 'private-eori-selector-734921'] as $prefix) {
        mt_srand(8917);
        $expectedNext = mt_rand();
        mt_srand(8917);
        try {
            Eori::fake(prefix: $prefix);
            test()->fail('Unqualified EORI Faker prefix must throw.');
        } catch (InvalidArgumentException $error) {
            expect($error->getMessage())->not->toContain($prefix === '' ? 'private-eori-selector-734921' : $prefix);
        }
        expect(mt_rand())->toBe($expectedNext);
    }
});

it('accepts lowercase qualified prefix options and generates canonical EORI text', function (): void {
    expect(Eori::fake(prefix: 'gb', seed: 0)->compact())->toBe('GB202145664520')
        ->and(Eori::fake(prefix: 'xi', seed: 0)->compact())->toBe('XI202145664520');
});
