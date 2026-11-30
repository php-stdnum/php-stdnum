<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Global\Imo;
use Stdnum\Global\Internal\ImoFaker;
use Stdnum\Support\Random;

require_once __DIR__.'/TestSupport.php';

beforeEach(function (): void {
    expect(is_subclass_of(Imo::class, Fakeable::class))->toBeTrue()->and(method_exists(Imo::class, 'fake'))->toBeTrue();
});

it('matches independent IMO seeds zero through1999 in the nonzero-leading synthetic subset', function (): void {
    $initials = [];
    $controls = [];
    foreach (array_slice(imoFakerFixture(), 0, 2000) as $seed => $row) {
        expect($row['seed'])->toBe($seed);
        $number = Imo::fake(seed: $seed, now: new DateTimeImmutable('2026-11-11'));
        $value = $number->compact();
        expect($number::class)->toBe(Imo::class)->and($value)->toBe($row['value'])
            ->and($value)->toMatch('/\A[1-9][0-9]{6}\z/D')
            ->and(Imo::fake(seed: $seed)->compact())->toBe($value)->and(Imo::check($value))->toBeNull()
            ->and(Imo::parse($value)->compact())->toBe($value)
            ->and((int) $value[6])->toBe(imoIndependentControl(substr($value, 0, 6)));
        $initials[(int) $value[0]] = true;
        $controls[(int) $value[6]] = true;
    }
    ksort($initials);
    ksort($controls);
    expect(array_keys($initials))->toBe(range(1, 9))->and(array_keys($controls))->toBe(range(0, 9));
});

it('preserves IMO signed extreme uint32-equivalent positional and named seeds', function (): void {
    $rows = imoFakerFixture();
    foreach (array_merge(array_slice($rows, 0, 2), [$rows[42]], array_slice($rows, 1999)) as $row) {
        $seed = $row['seed'];
        $now = new DateTimeImmutable('1800-01-01');
        expect(Imo::fake($seed)->compact())->toBe($row['value'])
            ->and(Imo::fake($seed, $now)->compact())->toBe($row['value'])
            ->and(Imo::fake(now: $now, seed: $seed)->compact())->toBe($row['value'])
            ->and(Imo::fake(seed: $seed & 0xFFFFFFFF)->compact())->toBe($row['value']);
    }
});

it('uses exactly six IMO local draws without retries or a nested stream', function (): void {
    expect(class_exists(ImoFaker::class))->toBeTrue();
    foreach ([0, 42, 1999, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $rows = array_values(array_filter(imoFakerFixture(), static fn (array $row): bool => $row['seed'] === $seed));
        expect($rows)->toHaveCount(1)->and($rows[0]['draws_u32'])->toHaveCount(6);
        $expected = new Random($seed);
        foreach ($rows[0]['draws_u32'] as $draw) {
            expect($expected->nextFloat())->toBe($draw / 4294967296);
        }
        $random = new Random($seed);
        expect(ImoFaker::build($random))->toBe($rows[0]['value'])
            ->and($random->nextFloat())->toBe($expected->nextFloat());
    }
});

it('ignores IMO null omitted supplied extreme and hostile clocks', function (): void {
    $expected = imoFakerFixture()[42]['value'];
    $clock = new class ('2026-11-11') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('IMO generation must not inspect a clock.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('IMO generation must not inspect a timestamp.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('IMO generation must not normalize a clock.');
        }
    };
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'),
        new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
        expect(Imo::fake(seed: 42, now: $now)->compact())->toBe($expected);
    }
    expect(Imo::fake(seed: 42)->compact())->toBe($expected);
});

it('preserves explicit IMO seed MT and consumes exactly one global draw for a null seed', function (): void {
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(418623);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(418623);
        Imo::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
        mt_srand(418623);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(418623);
        $value = Imo::fake(...$arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)->and($value)->toBe(Imo::fake(seed: $seed)->compact());
    }
});

it('protects exact IMO Faker signatures and actual wrongly typed arguments', function (): void {
    $method = new ReflectionMethod(Imo::class, 'fake');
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
    $marker = 'private-imo-faker-6328461';
    try {
        foreach ([['seed' => [$marker]], ['now' => [$marker]]] as $arguments) {
            mt_srand(418623);
            $expected = mt_rand();
            mt_srand(418623);
            try {
                Imo::fake(...$arguments);
                test()->fail('Faker must reject wrongly typed arguments.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Imo::class && ($frame['function'] ?? '') === 'fake'));
                expect($frames)->toHaveCount(1);
                foreach ($frames[0]['args'] as $argument) {
                    expect($argument)->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        expect((new ReflectionMethod(ImoFaker::class, 'build'))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
        try {
            ImoFaker::build([$marker]);
            test()->fail('Wrong helper argument must throw.');
        } catch (TypeError $error) {
            $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === ImoFaker::class));
            expect($frames)->toHaveCount(1)->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class)
                ->and((string) $error)->not->toContain($marker);
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
