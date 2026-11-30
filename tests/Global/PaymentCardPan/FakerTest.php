<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Global\PaymentCardPan;

function paymentCardPanFakerFixture(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['local_draws'])->toBe(1)
        ->and($fixture['specimens'])->toBe(['4111111111111111', '5555555555554444', '378282246310005', '6011111111111117'])
        ->and($fixture['rows'])->toHaveCount(2008);

    return $fixture;
}

beforeEach(function (): void {
    expect(is_subclass_of(PaymentCardPan::class, Fakeable::class))->toBeTrue()
        ->and(method_exists(PaymentCardPan::class, 'fake'))->toBeTrue();
});

it('samples only four exact official sandbox specimens over two thousand independent seeds', function (): void {
    $fixture = paymentCardPanFakerFixture();
    $seen = [];
    foreach ($fixture['rows'] as $row) {
        expect($fixture['specimens'][$row['index']])->toBe($row['value'])
            ->and(PaymentCardPan::fake(seed: $row['seed'])->compact())->toBe($row['value'])
            ->and(PaymentCardPan::fake($row['seed'] & 0xFFFFFFFF)->value())->toBe($row['value'])
            ->and(PaymentCardPan::check($row['value']))->toBeNull();
        $seen[$row['index']] = true;
    }
    ksort($seen);
    expect(array_keys($seen))->toBe([0, 1, 2, 3]);
});

it('ignores supplied extreme and hostile clocks during finite PAN specimen selection', function (): void {
    $expected = paymentCardPanFakerFixture()['rows'][42]['value'];
    $hostile = new class ('2026-11-11') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('PAN sampling must not inspect a clock.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('PAN sampling must not inspect a timestamp.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('PAN sampling must not normalize a clock.');
        }
    };
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'),
        new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $hostile] as $now) {
        expect(PaymentCardPan::fake(seed: 42, now: $now)->compact())->toBe($expected);
    }
});

it('leaves MT untouched for explicit seeds and consumes exactly one global seed draw otherwise', function (): void {
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(418623);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(418623);
        PaymentCardPan::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
        mt_srand(418623);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(418623);
        $value = PaymentCardPan::fake(...$arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)
            ->and($value)->toBe(PaymentCardPan::fake(seed: $seed)->compact());
    }
});

it('qualifies the exact public PAN Faker signature and protects actual wrong arguments', function (): void {
    $method = new ReflectionMethod(PaymentCardPan::class, 'fake');
    expect($method->isPublic())->toBeTrue()->and($method->isStatic())->toBeTrue()
        ->and((string) $method->getReturnType())->toBe('static');
    $parameters = $method->getParameters();
    expect(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['seed', 'now']);
    foreach ($parameters as $index => $parameter) {
        expect((string) $parameter->getType())->toBe(['?int', '?DateTimeImmutable'][$index])
            ->and($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull()
            ->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    try {
        foreach ([['seed' => ['4111111111111111']], ['now' => ['4111111111111111']]] as $arguments) {
            mt_srand(418623);
            $expected = mt_rand();
            mt_srand(418623);
            try {
                PaymentCardPan::fake(...$arguments);
                test()->fail('Wrong PAN sampling argument must throw.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain('4111111111111111');
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === PaymentCardPan::class && ($frame['function'] ?? '') === 'fake'));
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
