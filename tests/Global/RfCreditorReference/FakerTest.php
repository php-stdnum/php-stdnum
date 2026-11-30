<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Global\Internal\RfCreditorReferenceFaker;
use Stdnum\Global\RfCreditorReference;
use Stdnum\Support\Random;

function rfFakerFixture(): array
{
    $data = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)->and($data['algorithm'])->toBe('mulberry32')
        ->and($data['alphabet'])->toBe('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz')
        ->and($data['length_range'])->toBe([1, 21])->and($data['rows'])->toHaveCount(2008);

    return $data['rows'];
}

it('matches independent arbitrary-integer RF controls and mulberry32 seed expectations', function (): void {
    expect(is_subclass_of(RfCreditorReference::class, Fakeable::class))->toBeTrue();
    $lengths = $controls = $characters = [];
    foreach (rfFakerFixture() as $row) {
        $number = RfCreditorReference::fake(seed: $row['seed']);
        expect($number::class)->toBe(RfCreditorReference::class)->and($number->compact())->toBe($row['value'])
            ->and($number->getReference())->toBe(substr($row['value'], 4))->and($number->getCheckDigits())->toBe(substr($row['value'], 2, 2))
            ->and($number->getCheckDigits())->toMatch('/\A(?:0[2-9]|[1-8][0-9]|9[0-8])\z/D')
            ->and(strlen($number->getReference()))->toBe($row['reference_length']);
        $lengths[$row['reference_length']] = true;
        $controls[substr($row['value'], 2, 2)] = true;
        foreach (str_split($number->getReference()) as $character) {
            $characters[$character] = true;
        }
    }
    ksort($lengths);
    ksort($controls);
    ksort($characters);
    expect(array_keys($lengths))->toBe(range(1, 21))->and(count($controls))->toBe(97)
        ->and(implode('', array_keys($characters)))->toBe('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz');
});

it('consumes one length draw and one character draw per position without a retry or nested seed', function (): void {
    $rows = rfFakerFixture();
    foreach ([0, 1, 42, 1999, 2000, 2006, 2007] as $index) {
        $row = $rows[$index];
        $reference = new Random($row['seed']);
        foreach ($row['draws_u32'] as $word) {
            expect($reference->nextFloat())->toBe($word / 4294967296);
        }
        $actual = new Random($row['seed']);
        expect(RfCreditorReferenceFaker::build($actual))->toBe($row['value'])->and($actual->nextFloat())->toBe($reference->nextFloat());
    }
});

it('preserves extreme signed uint32-equivalent named and positional RF seed behavior', function (): void {
    $rows = rfFakerFixture();
    foreach (array_merge(array_slice($rows, 0, 2), [$rows[42]], array_slice($rows, 1999)) as $row) {
        $now = new DateTimeImmutable('1800-01-01');
        expect(RfCreditorReference::fake($row['seed'])->compact())->toBe($row['value'])
            ->and(RfCreditorReference::fake($row['seed'], $now)->compact())->toBe($row['value'])
            ->and(RfCreditorReference::fake(now: $now, seed: $row['seed'])->compact())->toBe($row['value'])
            ->and(RfCreditorReference::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact())->toBe($row['value']);
    }
});

it('ignores null extreme and hostile clocks for the synthetic RF Faker', function (): void {
    $clock = new class ('2026-11-11') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('RF Faker must not inspect clocks.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('RF Faker must not inspect timestamps.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('RF Faker must not normalize clocks.');
        }
    };
    $expected = rfFakerFixture()[42]['value'];
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
        expect(RfCreditorReference::fake(seed: 42, now: $now)->compact())->toBe($expected);
    }
});

it('leaves global MT untouched for explicit RF seeds and consumes exactly one global draw for null seeds', function (): void {
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(491738);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(491738);
        RfCreditorReference::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
        mt_srand(491738);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(491738);
        $raw = RfCreditorReference::fake(...$arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)->and($raw)->toBe(RfCreditorReference::fake(seed: $seed)->compact());
    }
});

it('protects RF Faker signature and mistyped input trace arguments before RNG consumption', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-rf-faker-275918';
    try {
        $method = new ReflectionMethod(RfCreditorReference::class, 'fake');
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
                RfCreditorReference::fake(...$arguments);
                test()->fail('Mistyped RF Faker input must throw.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === RfCreditorReference::class));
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
