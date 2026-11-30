<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\FI\Ytunnus;
use Stdnum\FI\YtunnusFormat;
use Stdnum\Tests\FI\Ytunnus\TestVectors;

beforeEach(function (): void {
    expect(class_exists(Ytunnus::class))->toBeTrue();
});

it('matches independently computed Finnish synthetic seeds and the source control equation', function (): void {
    try {
        expect(is_subclass_of(Ytunnus::class, Fakeable::class))->toBeTrue()->and(TestVectors::faker())->toHaveCount(134);
        foreach (TestVectors::faker() as $row) {
            $number = Ytunnus::fake(seed: $row['seed']);
            expect($number)->toBeInstanceOf(Ytunnus::class)->and($number::class)->toBe(Ytunnus::class)
                ->and($number->compact())->toBe($row['value'])->and(TestVectors::hasControl($number->compact()))->toBeTrue()
                ->and(Ytunnus::fake($row['seed'])->compact())->toBe($row['value'])
                ->and(Ytunnus::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact())->toBe($row['value'])
                ->and($number->getBody().$number->getCheckDigit())->toBe($row['value'])
                ->and(Ytunnus::parse($number->format(YtunnusFormat::Separated))->compact())->toBe($row['value']);
        }
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Unexpected Finnish Faker exception: '.$error::class);
    }
});

it('ignores Finnish Faker clocks without inspecting or normalizing the supplied object', function (): void {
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
            expect(Ytunnus::fake(seed: 42, now: $now)->compact())->toBe('60110340')
                ->and(Ytunnus::fake(42, $now)->compact())->toBe('60110340');
        }
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Unexpected Finnish Faker exception: '.$error::class);
    }
});

it('preserves global MT for explicit Finnish seeds and consumes exactly one omitted-seed draw', function (): void {
    try {
        foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
            mt_srand(712349);
            $expected = [mt_rand(), mt_rand(), mt_rand()];
            mt_srand(712349);
            Ytunnus::fake(seed: $seed);
            expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
        }
        foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
            mt_srand(712349);
            $seed = mt_rand(0, 0x7FFFFFFF);
            $expected = [mt_rand(), mt_rand(), mt_rand()];
            mt_srand(712349);
            $number = Ytunnus::fake(...$arguments);
            expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)
                ->and($number->compact())->toBe(Ytunnus::fake(seed: $seed)->compact());
        }
    } catch (Throwable $error) {
        if ($error instanceof \PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Unexpected Finnish Faker exception: '.$error::class);
    }
});

it('types and protects every Finnish Faker argument before randomness is consumed', function (): void {
    $old = ini_set('zend.exception_ignore_args', '0');
    $marker = 'private-ytunnus-faker-817263';
    try {
        $method = new ReflectionMethod(Ytunnus::class, 'fake');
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
                Ytunnus::fake(...$arguments);
                test()->fail('Finnish Faker arguments must retain their declared types.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Ytunnus::class));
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
