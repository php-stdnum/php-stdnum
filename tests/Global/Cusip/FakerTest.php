<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Global\Cusip;
use Stdnum\Global\InvalidCusipException;

function cusipFakerRows(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['algorithm'])->toBe('mulberry32')
        ->and($fixture['draws'])->toBe(8)->and($fixture['rows'])->toHaveCount(72);

    return $fixture['rows'];
}

beforeEach(function (): void {
    expect(class_exists(Cusip::class))->toBeTrue();
});

it('matches independent numeric CUSIP seeds and whole number congruences', function (): void {
    expect(is_subclass_of(Cusip::class, Fakeable::class))->toBeTrue();
    $controls = [];
    foreach (cusipFakerRows() as $row) {
        try {
            $number = Cusip::fake(seed: $row['seed']);
        } catch (InvalidCusipException|InvalidArgumentException $refusal) {
            $number = $refusal;
        }
        expect($number)->toBeInstanceOf(Cusip::class);
        $raw = $number->compact();
        expect($number::class)->toBe(Cusip::class)->and($raw)->toBe($row['value'])
            ->and(strlen($raw))->toBe(9)->and(ctype_digit($raw))->toBeTrue()
            ->and($number->getBody())->toBe(substr($row['value'], 0, 8))->and($number->getCheckDigit())->toBe($row['value'][8]);
        // Check the complete decimal number via a separate position grouping.
        $odd = (int) $raw[0] + (int) $raw[2] + (int) $raw[4] + (int) $raw[6];
        $even = array_map(static fn (string $digit): int => 2 * (int) $digit, [$raw[1], $raw[3], $raw[5], $raw[7]]);
        $total = $odd + array_sum(array_map(static fn (int $value): int => array_sum(str_split((string) $value)), $even)) + (int) $raw[8];
        expect($total % 10)->toBe(0);
        $controls[$raw[8]] = true;
    }
    ksort($controls);
    expect(array_keys($controls))->toBe(range(0, 9));
});

it('preserves signed uint32 equivalent named and positional CUSIP seeds', function (): void {
    $rows = cusipFakerRows();
    foreach (array_merge(array_slice($rows, 0, 2), [$rows[42]], array_slice($rows, 63)) as $row) {
        $now = new DateTimeImmutable('1800-01-01');
        expect(Cusip::fake($row['seed'])->compact())->toBe($row['value'])
            ->and(Cusip::fake($row['seed'], $now)->compact())->toBe($row['value'])
            ->and(Cusip::fake(now: $now, seed: $row['seed'])->compact())->toBe($row['value'])
            ->and(Cusip::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact())->toBe($row['value']);
    }
});

it('ignores null extreme and hostile clocks for synthetic CUSIP generation', function (): void {
    $clock = new class ('2026-11-12') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('CUSIP Faker must not inspect clocks.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('CUSIP Faker must not inspect timestamps.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('CUSIP Faker must not normalize clocks.');
        }
    };
    $expected = cusipFakerRows()[42]['value'];
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
        expect(Cusip::fake(seed: 42, now: $now)->compact())->toBe($expected);
    }
});

it('leaves global MT untouched for explicit CUSIP seeds and consumes exactly one null seed draw', function (): void {
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(491738);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(491738);
        Cusip::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
        mt_srand(491738);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(491738);
        $raw = Cusip::fake(...$arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)->and($raw)->toBe(Cusip::fake(seed: $seed)->compact());
    }
});

it('protects CUSIP Faker parameters and refuses mistyped input before RNG consumption', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-cusip-faker-275918';
    try {
        $method = new ReflectionMethod(Cusip::class, 'fake');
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
                Cusip::fake(...$arguments);
                test()->fail('Mistyped CUSIP Faker input must throw.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Cusip::class));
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
