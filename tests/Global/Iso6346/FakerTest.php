<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Global\Internal\Iso6346Faker;
use Stdnum\Global\Iso6346;
use Stdnum\Support\Random;

require_once __DIR__.'/TestSupport.php';

beforeEach(function (): void {
    expect(is_subclass_of(Iso6346::class, Fakeable::class))->toBeTrue()->and(method_exists(Iso6346::class, 'fake'))->toBeTrue();
});

it('matches independent container seeds zero through 1999 with all categories controls and zero prefixes', function (): void {
    $categories = [];
    $controls = [];
    $remainders = [];
    $leadingZeros = 0;
    foreach (array_slice(iso6346FakerFixture(), 0, 2000) as $seed => $row) {
        expect($row['seed'])->toBe($seed);
        $number = Iso6346::fake(seed: $seed, now: new DateTimeImmutable('2026-11-11'));
        $value = $number->compact();
        expect($number::class)->toBe(Iso6346::class)->and($value)->toBe($row['value'])
            ->and($value)->toMatch('/\A[A-Z]{3}[UJZ][0-9]{7}\z/D')
            ->and(Iso6346::fake(seed: $seed)->compact())->toBe($value)->and(Iso6346::check($value))->toBeNull()
            ->and(Iso6346::parse($value)->compact())->toBe($value)
            ->and((int) $value[10])->toBe(iso6346IndependentRemainder(substr($value, 0, 10)) % 10);
        $categories[$value[3]] = true;
        $controls[(int) $value[10]] = true;
        $remainders[iso6346IndependentRemainder(substr($value, 0, 10))] = true;
        $leadingZeros += $value[4] === '0' ? 1 : 0;
    }
    ksort($categories);
    ksort($controls);
    ksort($remainders);
    expect(array_keys($categories))->toBe(['J', 'U', 'Z'])->and(array_keys($controls))->toBe(range(0, 9))
        ->and(array_keys($remainders))->toBe(range(0, 10))->and($leadingZeros)->toBeGreaterThan(100);
});

it('preserves container signed extreme uint32 equivalent positional and named seeds', function (): void {
    $rows = iso6346FakerFixture();
    foreach (array_merge(array_slice($rows, 0, 2), [$rows[42]], array_slice($rows, 1999)) as $row) {
        $seed = $row['seed'];
        $now = new DateTimeImmutable('1800-01-01');
        expect(Iso6346::fake($seed)->compact())->toBe($row['value'])
            ->and(Iso6346::fake($seed, $now)->compact())->toBe($row['value'])
            ->and(Iso6346::fake(now: $now, seed: $seed)->compact())->toBe($row['value'])
            ->and(Iso6346::fake(seed: $seed & 0xFFFFFFFF)->compact())->toBe($row['value']);
    }
});

it('uses exactly ten container local draws without retries or a nested seed', function (): void {
    expect(class_exists(Iso6346Faker::class))->toBeTrue();
    foreach ([0, 42, 1999, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $rows = array_values(array_filter(iso6346FakerFixture(), static fn (array $row): bool => $row['seed'] === $seed));
        expect($rows)->toHaveCount(1)->and($rows[0]['draws_u32'])->toHaveCount(10);
        $expected = new Random($seed);
        foreach ($rows[0]['draws_u32'] as $draw) {
            expect($expected->nextFloat())->toBe($draw / 4294967296);
        }
        $random = new Random($seed);
        expect(Iso6346Faker::build($random))->toBe($rows[0]['value'])
            ->and($random->nextFloat())->toBe($expected->nextFloat());
    }
});

it('ignores container null omitted supplied extreme and hostile clocks', function (): void {
    $expected = iso6346FakerFixture()[42]['value'];
    $clock = new class ('2026-11-11') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('Container generation must not inspect a clock.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('Container generation must not inspect a timestamp.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('Container generation must not normalize a clock.');
        }
    };
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'),
        new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
        expect(Iso6346::fake(seed: 42, now: $now)->compact())->toBe($expected);
    }
    expect(Iso6346::fake(seed: 42)->compact())->toBe($expected);
});

it('preserves explicit container seed MT and consumes exactly one global draw for a null seed', function (): void {
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(418623);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(418623);
        Iso6346::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
        mt_srand(418623);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(418623);
        $value = Iso6346::fake(...$arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)->and($value)->toBe(Iso6346::fake(seed: $seed)->compact());
    }
});

it('protects exact container Faker signatures and actual wrongly typed arguments safely', function (): void {
    $method = new ReflectionMethod(Iso6346::class, 'fake');
    expect($method->isPublic())->toBeTrue()->and($method->isStatic())->toBeTrue()->and((string) $method->getReturnType())->toBe('static');
    $parameters = $method->getParameters();
    expect(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['seed', 'now']);
    foreach ($parameters as $index => $parameter) {
        expect((string) $parameter->getType())->toBe(['?int', '?DateTimeImmutable'][$index])
            ->and($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull()
            ->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-container-faker-6328461';
    try {
        foreach ([['seed' => [$marker]], ['now' => [$marker]]] as $arguments) {
            mt_srand(418623);
            $expected = mt_rand();
            mt_srand(418623);
            try {
                Iso6346::fake(...$arguments);
                test()->fail('Faker must reject wrongly typed arguments.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Iso6346::class && ($frame['function'] ?? '') === 'fake'));
                expect($frames)->toHaveCount(1);
                foreach ($frames[0]['args'] as $argument) {
                    expect($argument)->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
