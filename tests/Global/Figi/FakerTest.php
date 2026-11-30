<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Global\Figi;
use Stdnum\Global\InvalidFigiException;

function figiFakerRows(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['algorithm'])->toBe('mulberry32')
        ->and($fixture['draws'])->toBe(8)->and($fixture['rows'])->toHaveCount(56);

    return $fixture['rows'];
}

beforeEach(function (): void {
    expect(class_exists(Figi::class))->toBeTrue();
});

it('matches independent synthetic FIGI seed vectors and the complete decimal congruence', function (): void {
    $alphabet = '0123456789BCDFGHJKLMNPQRSTVWXYZ';
    $single = array_combine(str_split($alphabet), [0, 1, 2, 3, 4, 5, 6, 7, 8, 9,
        2, 3, 4, 6, 7, 8, 10, 2, 3, 4, 5, 7, 8, 9, 10, 11, 4, 5, 6, 7, 8]);
    $double = array_combine(str_split($alphabet), [0, 2, 4, 6, 8, 1, 3, 5, 7, 9,
        4, 6, 8, 3, 5, 7, 11, 4, 6, 8, 10, 5, 7, 9, 11, 13, 8, 10, 12, 14, 7]);
    expect(is_subclass_of(Figi::class, Fakeable::class))->toBeTrue();
    $controls = [];
    foreach (figiFakerRows() as $row) {
        try {
            $number = Figi::fake(seed: $row['seed']);
        } catch (InvalidFigiException|InvalidArgumentException $refusal) {
            $number = $refusal;
        }
        expect($number)->toBeInstanceOf(Figi::class);
        $raw = $number->compact();
        expect($number::class)->toBe(Figi::class)->and($raw)->toBe($row['value'])->and(strlen($raw))->toBe(12)
            ->and(substr($raw, 0, 3))->toBe('BBG')->and($number->getProviderPrefix())->toBe('BB')
            ->and($number->getBody())->toBe(substr($row['value'], 3, 8))->and($number->getCheckDigit())->toBe($row['value'][11]);
        foreach (str_split(substr($raw, 3, 8)) as $character) {
            expect(array_key_exists($character, $single))->toBeTrue();
        }
        $total = (int) $raw[11];
        foreach ([0, 2, 4, 6, 8, 10] as $position) {
            $total += $single[$raw[$position]];
        }
        foreach ([1, 3, 5, 7, 9] as $position) {
            $total += $double[$raw[$position]];
        }
        expect($total % 10)->toBe(0);
        $controls[$raw[11]] = true;
    }
    ksort($controls);
    expect(array_keys($controls))->toBe(range(0, 9));
});

it('preserves signed and uint32 equivalent named and positional FIGI seeds', function (): void {
    $rows = figiFakerRows();
    foreach (array_merge(array_slice($rows, 0, 2), [$rows[42]], array_slice($rows, 47)) as $row) {
        $now = new DateTimeImmutable('1800-01-01');
        expect(Figi::fake($row['seed'])->compact())->toBe($row['value'])
            ->and(Figi::fake($row['seed'], $now)->compact())->toBe($row['value'])
            ->and(Figi::fake(now: $now, seed: $row['seed'])->compact())->toBe($row['value'])
            ->and(Figi::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact())->toBe($row['value']);
    }
});

it('ignores null extreme and hostile clocks for synthetic FIGI generation', function (): void {
    $clock = new class ('2026-11-12') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('FIGI Faker must not inspect clocks.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('FIGI Faker must not inspect timestamps.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('FIGI Faker must not normalize clocks.');
        }
    };
    $expected = figiFakerRows()[42]['value'];
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
        expect(Figi::fake(seed: 42, now: $now)->compact())->toBe($expected);
    }
});

it('leaves global MT untouched for explicit FIGI seeds and consumes exactly one null seed draw', function (): void {
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(491738);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(491738);
        Figi::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
        mt_srand(491738);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(491738);
        $raw = Figi::fake(...$arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)->and($raw)->toBe(Figi::fake(seed: $seed)->compact());
    }
});

it('protects FIGI Faker parameters and refuses mistyped input before RNG consumption', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-figi-faker-918527';
    try {
        $method = new ReflectionMethod(Figi::class, 'fake');
        expect($method->isPublic())->toBeTrue()->and($method->isStatic())->toBeTrue()->and((string) $method->getReturnType())->toBe('static');
        $parameters = $method->getParameters();
        expect(array_column($parameters, 'name'))->toBe(['seed', 'now']);
        foreach ($parameters as $index => $parameter) {
            expect((string) $parameter->getType())->toBe(['?int', '?DateTimeImmutable'][$index])
                ->and($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull()
                ->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
        }
        foreach ([['seed' => [$marker]], ['now' => [$marker]]] as $arguments) {
            mt_srand(491738);
            $expected = mt_rand();
            mt_srand(491738);
            try {
                Figi::fake(...$arguments);
                test()->fail('Mistyped FIGI Faker input must throw.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Figi::class));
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
