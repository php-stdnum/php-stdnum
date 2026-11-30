<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\CZ\Ico;
use Stdnum\Tests\CZ\Ico\TestVectors;

beforeEach(function (): void {
    expect(class_exists(Ico::class))->toBeTrue();
});

it('matches independently computed Czech IČO synthetic seeds and the source control equation', function (): void {
    try {
        expect(is_subclass_of(Ico::class, Fakeable::class))->toBeTrue()->and(TestVectors::faker())->toHaveCount(38);
        foreach (TestVectors::faker() as $row) {
            $number = Ico::fake(seed: $row['seed']);
            expect($number)->toBeInstanceOf(Ico::class)->and($number::class)->toBe(Ico::class)
                ->and($number->compact())->toBe($row['value'])->and(TestVectors::hasControl($number->compact()))->toBeTrue()
                ->and(Ico::fake($row['seed'])->compact())->toBe($row['value'])
                ->and(Ico::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact())->toBe($row['value'])
                ->and($number->getBody().$number->getCheckDigit())->toBe($row['value']);
        }
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Unexpected Czech IČO Faker exception: '.$error::class);
    }
});

it('ignores Czech IČO Faker clocks without inspecting or normalizing the supplied object', function (): void {
    try {
        $clock = new class ('2026-11-12') extends DateTimeImmutable {
            public function format(string $format): string
            {
                throw new LogicException('Business ID generation must not inspect dates.');
            }

            public function getTimestamp(): int
            {
                throw new LogicException('Business ID generation must not inspect timestamps.');
            }

            public function setTimezone(DateTimeZone $timezone): static
            {
                throw new LogicException('Business ID generation must not normalize clocks.');
            }
        };
        foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
            expect(Ico::fake(seed: 42, now: $now)->compact())->toBe('64861520')
                ->and(Ico::fake(42, $now)->compact())->toBe('64861520');
        }
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Unexpected Czech IČO Faker exception: '.$error::class);
    }
});

it('preserves global MT for explicit Czech IČO seeds and consumes exactly one omitted-seed draw', function (): void {
    try {
        foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
            mt_srand(712349);
            $expected = [mt_rand(), mt_rand(), mt_rand()];
            mt_srand(712349);
            Ico::fake(seed: $seed);
            expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
        }
        foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
            mt_srand(712349);
            $seed = mt_rand(0, 0x7FFFFFFF);
            $expected = [mt_rand(), mt_rand(), mt_rand()];
            mt_srand(712349);
            $number = Ico::fake(...$arguments);
            expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)
                ->and($number->compact())->toBe(Ico::fake(seed: $seed)->compact());
        }
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Unexpected Czech IČO Faker exception: '.$error::class);
    }
});

it('types and protects every Czech IČO Faker argument before randomness is consumed', function (): void {
    $old = ini_set('zend.exception_ignore_args', '0');
    $marker = 'private-ico-faker-817263';
    try {
        $method = new ReflectionMethod(Ico::class, 'fake');
        expect($method->isPublic())->toBeTrue()->and($method->isStatic())->toBeTrue()->and((string) $method->getReturnType())->toBe('static');
        $parameters = $method->getParameters();
        expect(array_column($parameters, 'name'))->toBe(['seed', 'now']);
        foreach ($parameters as $index => $parameter) {
            expect((string) $parameter->getType())->toBe(['?int', '?DateTimeImmutable'][$index])
                ->and($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull()
                ->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
        }
        foreach ([['seed' => [$marker]], ['now' => [$marker]]] as $arguments) {
            mt_srand(712349);
            $expected = mt_rand();
            mt_srand(712349);
            try {
                Ico::fake(...$arguments);
                test()->fail('Czech IČO Faker arguments must retain their declared types.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Ico::class));
                expect($frames)->toHaveCount(1);
                foreach ($frames[0]['args'] as $argument) {
                    expect($argument)->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $old);
    }
});
