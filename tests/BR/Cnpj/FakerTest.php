<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BR\Cnpj;
use Stdnum\Contract\Fakeable;
use Stdnum\Tests\BR\Cnpj\TestVectors;

function cnpjFakerContract(Closure $checks): void
{
    try {
        $checks();
    } catch (\PHPUnit\Framework\AssertionFailedError $error) {
        throw $error;
    } catch (Throwable $error) {
        test()->fail('Unexpected CNPJ Faker exception: '.$error::class);
    }
}

beforeEach(function (): void {
    expect(class_exists(Cnpj::class))->toBeTrue();
});

it('matches independently constructed numeric and alphanumeric CNPJ seeds without circular validator acceptance', function (): void {
    cnpjFakerContract(function (): void {
        expect(is_subclass_of(Cnpj::class, Fakeable::class))->toBeTrue();
        $rows = TestVectors::faker();
        expect($rows)->toHaveCount(140);
        $controls = [[], []];
        $leadingZero = false;
        foreach ($rows as $row) {
            $number = Cnpj::fake(alphanumeric: $row['alphanumeric'], seed: $row['seed']);
            $raw = $number->compact();
            expect($number)->toBeInstanceOf(Cnpj::class)->and($number::class)->toBe(Cnpj::class)
                ->and($raw)->toBe($row['value'])->and(TestVectors::hasControls($raw))->toBeTrue()
                ->and($number->getBody())->toBe(substr($row['value'], 0, 12))
                ->and($number->getRoot())->toBe(substr($row['value'], 0, 8))
                ->and($number->getEstablishmentOrder())->toBe(substr($row['value'], 8, 4))
                ->and($number->getCheckDigits())->toBe(substr($row['value'], 12));
            expect(preg_match($row['alphanumeric'] ? '/\A[A-Z][0-9A-Z]{11}[0-9]{2}\z/D' : '/\A[0-9]{14}\z/D', $raw))->toBe(1);
            if (! $row['alphanumeric']) {
                expect(Cnpj::fake(seed: $row['seed'])->compact())->toBe($raw);
                $leadingZero = $leadingZero || $raw[0] === '0';
            }
            $controls[0][$raw[12]] = true;
            $controls[1][$raw[13]] = true;
        }
        expect($leadingZero)->toBeTrue();
        foreach ($controls as $seen) {
            ksort($seen);
            expect(array_keys($seen))->toBe(range(0, 9));
        }
    });
});

it('preserves signed uint32 equivalent and positional CNPJ Faker arguments in both domains', function (): void {
    cnpjFakerContract(function (): void {
        foreach (TestVectors::faker() as $row) {
            $now = new DateTimeImmutable('1800-01-01');
            expect(Cnpj::fake($row['alphanumeric'], $row['seed'], $now)->compact())->toBe($row['value'])
                ->and(Cnpj::fake(now: $now, seed: $row['seed'], alphanumeric: $row['alphanumeric'])->compact())->toBe($row['value'])
                ->and(Cnpj::fake(alphanumeric: $row['alphanumeric'], seed: $row['seed'] & 0xFFFFFFFF)->compact())->toBe($row['value']);
        }
    });
});

it('ignores null extreme and hostile CNPJ Faker clocks in both domains', function (): void {
    cnpjFakerContract(function (): void {
        $clock = new class ('2026-11-12') extends DateTimeImmutable {
            public function format(string $format): string
            {
                throw new LogicException('CNPJ Faker must not inspect clocks.');
            }

            public function getTimestamp(): int
            {
                throw new LogicException('CNPJ Faker must not inspect timestamps.');
            }

            public function setTimezone(DateTimeZone $timezone): static
            {
                throw new LogicException('CNPJ Faker must not normalize clocks.');
            }
        };
        foreach ([false, true] as $alphanumeric) {
            $expected = Cnpj::fake(alphanumeric: $alphanumeric, seed: 42)->compact();
            foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
                expect(Cnpj::fake(alphanumeric: $alphanumeric, seed: 42, now: $now)->compact())->toBe($expected);
            }
        }
    });
});

it('preserves global MT for explicit CNPJ seeds and consumes exactly one null seed draw per domain', function (): void {
    cnpjFakerContract(function (): void {
        foreach ([false, true] as $alphanumeric) {
            foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
                mt_srand(491738);
                $expected = [mt_rand(), mt_rand(), mt_rand()];
                mt_srand(491738);
                Cnpj::fake(alphanumeric: $alphanumeric, seed: $seed);
                expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
            }
            foreach ([['alphanumeric' => $alphanumeric], ['alphanumeric' => $alphanumeric, 'seed' => null], [$alphanumeric, null, null], ['alphanumeric' => $alphanumeric, 'now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
                mt_srand(491738);
                $seed = mt_rand(0, 0x7FFFFFFF);
                $expected = [mt_rand(), mt_rand(), mt_rand()];
                mt_srand(491738);
                $raw = Cnpj::fake(...$arguments)->compact();
                expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)
                    ->and($raw)->toBe(Cnpj::fake(alphanumeric: $alphanumeric, seed: $seed)->compact());
            }
        }
        mt_srand(491738);
        $seed = mt_rand(0, 0x7FFFFFFF);
        mt_srand(491738);
        expect(Cnpj::fake()->compact())->toBe(Cnpj::fake(seed: $seed)->compact());
    });
});

it('protects all CNPJ Faker parameters and rejects type errors before consuming random state', function (): void {
    cnpjFakerContract(function (): void {
        $oldArgs = ini_set('zend.exception_ignore_args', '0');
        $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
        $marker = 'private-cnpj-faker-275918';
        try {
            $method = new ReflectionMethod(Cnpj::class, 'fake');
            expect($method->isPublic())->toBeTrue()->and($method->isStatic())->toBeTrue()->and((string) $method->getReturnType())->toBe('static');
            $parameters = $method->getParameters();
            expect(array_column($parameters, 'name'))->toBe(['alphanumeric', 'seed', 'now']);
            foreach ($parameters as $index => $parameter) {
                expect((string) $parameter->getType())->toBe(['bool', '?int', '?DateTimeImmutable'][$index])
                    ->and($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBe([false, null, null][$index])
                    ->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            }
            foreach (['alphanumeric', 'seed', 'now'] as $parameter) {
                mt_srand(491738);
                $expected = mt_rand();
                mt_srand(491738);
                try {
                    Cnpj::fake(...[$parameter => [$marker]]);
                    test()->fail('Mistyped CNPJ Faker input must throw.');
                } catch (TypeError $error) {
                    expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                    $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Cnpj::class));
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
});
