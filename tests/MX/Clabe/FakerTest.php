<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\MX\Clabe;

function clabeFakerFixture(): array
{
    $data = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)->and($data['algorithm'])->toBe('mulberry32')
        ->and($data['draws'])->toBe(17)->and($data['rows'])->toHaveCount(2008);

    return $data['rows'];
}

beforeEach(function (): void {
    expect(class_exists(Clabe::class))->toBeTrue();
});

it('matches independent CLABE checksum and seventeen draw mulberry32 seed expectations', function (): void {
    expect(is_subclass_of(Clabe::class, Fakeable::class))->toBeTrue();
    $controls = [];
    foreach (clabeFakerFixture() as $row) {
        $number = Clabe::fake(seed: $row['seed']);
        expect($number::class)->toBe(Clabe::class)->and($number->compact())->toBe($row['value'])
            ->and($number->getBody())->toBe(substr($row['value'], 0, 17))
            ->and($number->getInstitutionCode())->toBe(substr($row['value'], 0, 3))
            ->and($number->getPlazaOrProductCode())->toBe(substr($row['value'], 3, 3))
            ->and($number->getAccountReference())->toBe(substr($row['value'], 6, 11))
            ->and($number->getCheckDigit())->toBe(substr($row['value'], 17))
            ->and(Clabe::isValid($number->compact()))->toBeTrue();
        $controls[$number->getCheckDigit()] = true;
    }
    ksort($controls);
    expect(array_keys($controls))->toBe(range(0, 9));
});

it('preserves signed uint32 equivalent named and positional CLABE seeds', function (): void {
    $rows = clabeFakerFixture();
    foreach (array_merge(array_slice($rows, 0, 2), [$rows[42]], array_slice($rows, 1999)) as $row) {
        $now = new DateTimeImmutable('1800-01-01');
        expect(Clabe::fake($row['seed'])->compact())->toBe($row['value'])
            ->and(Clabe::fake($row['seed'], $now)->compact())->toBe($row['value'])
            ->and(Clabe::fake(now: $now, seed: $row['seed'])->compact())->toBe($row['value'])
            ->and(Clabe::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact())->toBe($row['value']);
    }
});

it('ignores null extreme and hostile clocks for the synthetic CLABE Faker', function (): void {
    $clock = new class ('2026-11-12') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('CLABE Faker must not inspect clocks.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('CLABE Faker must not inspect timestamps.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('CLABE Faker must not normalize clocks.');
        }
    };
    $expected = clabeFakerFixture()[42]['value'];
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
        expect(Clabe::fake(seed: 42, now: $now)->compact())->toBe($expected);
    }
});

it('leaves global MT untouched for explicit CLABE seeds and consumes one draw for null seeds', function (): void {
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(491738);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(491738);
        Clabe::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
        mt_srand(491738);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(491738);
        $raw = Clabe::fake(...$arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)->and($raw)->toBe(Clabe::fake(seed: $seed)->compact());
    }
});

it('protects CLABE Faker parameters and refuses mistyped input before RNG consumption', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-clabe-faker-275918';
    try {
        $method = new ReflectionMethod(Clabe::class, 'fake');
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
                Clabe::fake(...$arguments);
                test()->fail('Mistyped CLABE Faker input must throw.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Clabe::class));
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
