<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\US\Rtn;
use Stdnum\US\RtnSeries;

function rtnFakerFixture(): array
{
    $data = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)->and($data['algorithm'])->toBe('mulberry32')
        ->and($data['prefix_range'])->toBe([1, 12])->and($data['rows'])->toHaveCount(2008);

    return $data['rows'];
}

beforeEach(function (): void {
    expect(class_exists(Rtn::class))->toBeTrue();
});

it('matches independent ABA checksum and two draw mulberry32 seed expectations', function (): void {
    expect(is_subclass_of(Rtn::class, Fakeable::class))->toBeTrue();
    $prefixes = $controls = [];
    foreach (rtnFakerFixture() as $row) {
        $number = Rtn::fake(seed: $row['seed']);
        expect($number::class)->toBe(Rtn::class)->and($number->compact())->toBe($row['value'])
            ->and($number->getBody())->toBe(substr($row['value'], 0, 8))
            ->and($number->getPrefix())->toBe(substr($row['value'], 0, 2))
            ->and($number->getSeries())->toBe(RtnSeries::Regular)
            ->and($number->getCheckDigit())->toBe(substr($row['value'], 8));
        $prefixes[$number->getPrefix()] = true;
        $controls[$number->getCheckDigit()] = true;
    }
    ksort($prefixes);
    ksort($controls);
    expect(array_map('strval', array_keys($prefixes)))->toBe(array_map(static fn (int $n): string => sprintf('%02d', $n), range(1, 12)))
        ->and(array_keys($controls))->toBe(range(0, 9));
});

it('preserves signed uint32 equivalent named and positional routing seeds', function (): void {
    $rows = rtnFakerFixture();
    foreach (array_merge(array_slice($rows, 0, 2), [$rows[42]], array_slice($rows, 1999)) as $row) {
        $now = new DateTimeImmutable('1800-01-01');
        expect(Rtn::fake($row['seed'])->compact())->toBe($row['value'])
            ->and(Rtn::fake($row['seed'], $now)->compact())->toBe($row['value'])
            ->and(Rtn::fake(now: $now, seed: $row['seed'])->compact())->toBe($row['value'])
            ->and(Rtn::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact())->toBe($row['value']);
    }
});

it('ignores null extreme and hostile clocks for the synthetic routing Faker', function (): void {
    $clock = new class ('2026-11-12') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('Routing Faker must not inspect clocks.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('Routing Faker must not inspect timestamps.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('Routing Faker must not normalize clocks.');
        }
    };
    $expected = rtnFakerFixture()[42]['value'];
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
        expect(Rtn::fake(seed: 42, now: $now)->compact())->toBe($expected);
    }
});

it('leaves global MT untouched for explicit routing seeds and consumes one draw for null seeds', function (): void {
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(491738);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(491738);
        Rtn::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
        mt_srand(491738);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(491738);
        $raw = Rtn::fake(...$arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)->and($raw)->toBe(Rtn::fake(seed: $seed)->compact());
    }
});

it('protects routing Faker parameters and refuses mistyped input before RNG consumption', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-rtn-faker-275918';
    try {
        $method = new ReflectionMethod(Rtn::class, 'fake');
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
                Rtn::fake(...$arguments);
                test()->fail('Mistyped routing Faker input must throw.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Rtn::class));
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
