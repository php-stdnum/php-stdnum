<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CH\Uid;
use Stdnum\Support\Random;

it('constructs 2000 UID specimens in the current nonzero eCH subset with independent arithmetic', function (): void {
    expect(class_exists(Uid::class))->toBeTrue();
    $now = new DateTimeImmutable('2026-11-08T12:34:56+03:00');
    $residues = [];
    for ($seed = 0; $seed < 2000; $seed++) {
        try {
            $uid = Uid::fake(seed: $seed, now: $now);
        } catch (Throwable $exception) {
            test()->fail('UID structural construction failed with '.$exception::class.'.');
        }
        $value = $uid->value();
        expect($uid)->toBeInstanceOf(Uid::class)->and(preg_match('/\ACHE[1-9][0-9]{8}\z/D', $value))->toBe(1)
            ->and(Uid::parse($value)->compact())->toBe($value)->and(Uid::check($value))->toBeNull()
            ->and(Uid::fake(seed: $seed, now: $now)->value())->toBe($value);
        $sum = (int) $value[3] * 5 + (int) $value[4] * 4 + (int) $value[5] * 3 + (int) $value[6] * 2
            + (int) $value[7] * 7 + (int) $value[8] * 6 + (int) $value[9] * 5 + (int) $value[10] * 4;
        $residue = $sum % 11;
        expect($residue)->not->toBe(1)->and(($sum + (int) $value[11]) % 11)->toBe(0);
        $residues[$residue] = true;
        // The qualified generator's first draw is a seven-digit nonzero prefix.
        $rng = new Random($seed);
        expect(substr($value, 3, 7))->toBe((string) $rng->nextInt(1_000_000, 9_999_999));
    }
    ksort($residues);
    expect(array_keys($residues))->toBe([0, 2, 3, 4, 5, 6, 7, 8, 9, 10]);
});

it('normalizes signed UID seeds and ignores the optional reference instant', function (): void {
    expect(class_exists(Uid::class))->toBeTrue();
    $past = new DateTimeImmutable('1900-01-01T23:59:59-12:00');
    $future = new DateTimeImmutable('9999-12-31T00:00:00Z');
    foreach ([0, 1, 42, -1, -42, 0xFFFFFFFF, 0x100000000, 42 + 0x100000000, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $expected = Uid::fake(seed: $seed)->value();
        expect(Uid::fake($seed, $past)->value())->toBe($expected)
            ->and(Uid::fake(seed: $seed, now: $future)->value())->toBe($expected)
            ->and(Uid::fake(seed: $seed, now: null)->value())->toBe($expected)
            ->and(Uid::fake(seed: $seed & 0xFFFFFFFF)->value())->toBe($expected);
    }
    $parameters = (new ReflectionMethod(Uid::class, 'fake'))->getParameters();
    expect(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['seed', 'now']);
    foreach ($parameters as $parameter) {
        expect($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull();
    }
});

it('consumes exactly the established global seed draw only when UID seed is null', function (): void {
    expect(class_exists(Uid::class))->toBeTrue();
    foreach ([0, 42, -42, PHP_INT_MIN] as $seed) {
        mt_srand(17091);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(17091);
        Uid::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    mt_srand(8292);
    $derivedSeed = mt_rand(0, 0x7FFFFFFF);
    $expected = [mt_rand(), mt_rand(), mt_rand()];
    $expectedUid = Uid::fake(seed: $derivedSeed)->value();
    mt_srand(8292);
    expect(Uid::fake()->value())->toBe($expectedUid)->and([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
});

it('does not inspect a supplied UID reference clock', function (): void {
    expect(class_exists(Uid::class))->toBeTrue();
    $clock = new class ('2026-11-08') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('An undated structural UID must not inspect the clock.');
        }
    };
    try {
        $value = Uid::fake(seed: 42, now: $clock)->value();
    } catch (Throwable $exception) {
        test()->fail('An ignored clock was inspected: '.$exception::class.'.');
    }
    expect($value)->toBe(Uid::fake(seed: 42)->value());
});

it('refuses wrong UID Faker argument types using the native contract', function (): void {
    expect(class_exists(Uid::class))->toBeTrue();
    foreach (['1', 1.0, true, [], new stdClass()] as $seed) {
        expect(static fn () => Uid::fake(seed: $seed))->toThrow(TypeError::class);
    }
    foreach (['2026-11-08', 1, false, [], new DateTime(), new stdClass()] as $clock) {
        expect(static fn () => Uid::fake(now: $clock))->toThrow(TypeError::class);
    }
    expect(static fn () => Uid::fake(registered: true))->toThrow(Error::class);
});

it('preserves the seeded UID prefix and choice among usable control digits', function (int $seed, string $value): void {
    // Independent Mulberry32 draws and eCH's weights 5,4,3,2,7,6,5,4.
    expect(Uid::fake(seed: $seed)->value())->toBe($value);
})->with([[0, 'CHE339786206'], [1, 'CHE664366501'], [8, 'CHE240665661'], [33, 'CHE595692172']]);
