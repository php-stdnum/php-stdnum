<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\PL\Internal\RegonFaker;
use Stdnum\PL\Regon;
use Stdnum\Support\Random;

require_once __DIR__.'/Assertions.php';

it('matches independent REGON entity and local unit checksum and mulberry32 expectations', function (): void {
    regonSuccess(function (): void {
        expect(is_subclass_of(Regon::class, Fakeable::class))->toBeTrue();
        $data = regonFixture('faker');
        expect($data['algorithm'])->toBe('mulberry32')->and($data['rows'])->toHaveCount(208);
        foreach ($data['rows'] as $row) {
            foreach ([false, true] as $localUnit) {
                $expected = $row[$localUnit ? 'local_unit' : 'entity'];
                $number = Regon::fake(localUnit: $localUnit, seed: $row['seed']);
                expect($number)->toBeInstanceOf(Regon::class)->and($number->compact())->toBe($expected)
                    ->and($number->getParentRegon())->toBe($row['entity'])
                    ->and($number->getLocalUnit())->toBe($localUnit ? substr($expected, 9, 4) : null)
                    ->and($number->getCheckDigit())->toBe(substr($expected, -1));
            }
        }
    });
});

it('uses exactly eight or twelve local decimal draws for the REGON Faker', function (): void {
    regonSuccess(function (): void {
        $rows = regonFixture('faker')['rows'];
        foreach ([0, 1, 42, 199, 200, 206, 207] as $index) {
            $row = $rows[$index];
            foreach ([false, true] as $localUnit) {
                $rng = new Random($row['seed']);
                $expected = $row[$localUnit ? 'local_unit' : 'entity'];
                expect(RegonFaker::build($rng, $localUnit))->toBe($expected)
                    ->and($rng->nextFloat())->toBe($row[$localUnit ? 'next_local_u32' : 'next_entity_u32'] / 4294967296);
            }
        }
    });
});

it('preserves REGON default named positional and uint32 equivalent seeds', function (): void {
    regonSuccess(function (): void {
        $row = regonFixture('faker')['rows'][42];
        foreach ([42, 42 + 4294967296, 42 - 4294967296] as $seed) {
            expect(Regon::fake(seed: $seed)->compact())->toBe($row['entity'])
                ->and(Regon::fake(false, $seed)->compact())->toBe($row['entity'])
                ->and(Regon::fake(true, $seed)->compact())->toBe($row['local_unit'])
                ->and(Regon::fake(seed: $seed, localUnit: true)->compact())->toBe($row['local_unit']);
        }
    });
});

it('ignores REGON null extreme and hostile clocks without inspection', function (): void {
    regonSuccess(function (): void {
        $clock = new class ('2026-11-12') extends DateTimeImmutable {
            public function format(string $format): string
            {
                throw new LogicException('The structural REGON Faker must not inspect clocks.');
            }

            public function getTimestamp(): int
            {
                throw new LogicException('The structural REGON Faker must not inspect timestamps.');
            }

            public function setTimezone(DateTimeZone $timezone): static
            {
                throw new LogicException('The structural REGON Faker must not normalize clocks.');
            }
        };
        $row = regonFixture('faker')['rows'][42];
        foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
            foreach ([false, true] as $localUnit) {
                expect(Regon::fake(localUnit: $localUnit, seed: 42, now: $now)->compact())->toBe($row[$localUnit ? 'local_unit' : 'entity']);
            }
        }
    });
});

it('preserves global MT for explicit REGON seeds and consumes one draw for null seeds', function (): void {
    regonSuccess(function (): void {
        foreach ([false, true] as $localUnit) {
            foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
                mt_srand(492713);
                $expected = [mt_rand(), mt_rand(), mt_rand()];
                mt_srand(492713);
                Regon::fake(localUnit: $localUnit, seed: $seed);
                expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
            }
            foreach ([['localUnit' => $localUnit], ['localUnit' => $localUnit, 'seed' => null], [$localUnit, null, null], ['localUnit' => $localUnit, 'now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
                mt_srand(492713);
                $seed = mt_rand(0, 0x7FFFFFFF);
                $expected = [mt_rand(), mt_rand(), mt_rand()];
                mt_srand(492713);
                $raw = Regon::fake(...$arguments)->compact();
                expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)
                    ->and($raw)->toBe(Regon::fake(localUnit: $localUnit, seed: $seed)->compact());
            }
        }
    });
});

it('protects the REGON Faker typed signature and mistyped arguments before RNG consumption', function (): void {
    regonSuccess(function (): void {
        $oldArgs = ini_set('zend.exception_ignore_args', '0');
        $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
        $marker = 'private-regon-faker-492713';
        try {
            $method = new ReflectionMethod(Regon::class, 'fake');
            expect($method->isPublic())->toBeTrue()->and($method->isStatic())->toBeTrue()->and((string) $method->getReturnType())->toBe('static');
            $parameters = $method->getParameters();
            expect(array_column($parameters, 'name'))->toBe(['localUnit', 'seed', 'now']);
            foreach ($parameters as $index => $parameter) {
                expect((string) $parameter->getType())->toBe(['bool', '?int', '?DateTimeImmutable'][$index])
                    ->and($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBe($index === 0 ? false : null)
                    ->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
            }
            foreach ([['localUnit' => [$marker]], ['seed' => [$marker]], ['now' => [$marker]]] as $arguments) {
                mt_srand(492713);
                $expected = mt_rand();
                mt_srand(492713);
                try {
                    Regon::fake(...$arguments);
                    test()->fail('A mistyped REGON Faker argument must throw.');
                } catch (TypeError $error) {
                    expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                    $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Regon::class));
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
