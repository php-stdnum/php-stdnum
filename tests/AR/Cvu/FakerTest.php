<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AR\Cvu;
use Stdnum\AR\InvalidCvuException;
use Stdnum\Contract\Fakeable;

function cvuFakerRows(): array
{
    $data = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)->and($data['algorithm'])->toBe('mulberry32')
        ->and($data['draws'])->toBe(16)->and($data['rows'])->toHaveCount(72);

    return $data['rows'];
}

beforeEach(function (): void {
    expect(class_exists(Cvu::class))->toBeTrue();
});

it('matches independent CVU numeric congruences and sixteen draw seed expectations', function (): void {
    expect(is_subclass_of(Cvu::class, Fakeable::class))->toBeTrue();
    $controls = [[], []];
    foreach (cvuFakerRows() as $row) {
        // This factory has no constraint options: every correctly typed seed
        // must return a number, without an argument or domain refusal.
        try {
            $number = Cvu::fake(seed: $row['seed']);
        } catch (InvalidCvuException|InvalidArgumentException $refusal) {
            $number = $refusal;
        }
        expect($number)->toBeInstanceOf(Cvu::class);
        expect($number::class)->toBe(Cvu::class)->and($number->compact())->toBe($row['value'])
            ->and(substr($number->compact(), 0, 3))->toBe('000')
            ->and($number->compact()[8])->toBe('0')
            ->and($number->getPspCode())->toBe(substr($row['value'], 3, 4))
            ->and($number->getCustomerReference())->toBe(substr($row['value'], 9, 12))
            ->and($number->getFirstCheckDigit())->toBe($row['value'][7])
            ->and($number->getSecondCheckDigit())->toBe($row['value'][21]);
        $controls[0][$number->getFirstCheckDigit()] = true;
        $controls[1][$number->getSecondCheckDigit()] = true;
    }
    foreach ($controls as $seen) {
        ksort($seen);
        expect(array_keys($seen))->toBe(range(0, 9));
    }
});

it('preserves signed uint32 equivalent named and positional CVU seeds', function (): void {
    $rows = cvuFakerRows();
    foreach (array_merge(array_slice($rows, 0, 2), [$rows[42]], array_slice($rows, 63)) as $row) {
        $now = new DateTimeImmutable('1800-01-01');
        expect(Cvu::fake($row['seed'])->compact())->toBe($row['value'])
            ->and(Cvu::fake($row['seed'], $now)->compact())->toBe($row['value'])
            ->and(Cvu::fake(now: $now, seed: $row['seed'])->compact())->toBe($row['value'])
            ->and(Cvu::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact())->toBe($row['value']);
    }
});

it('ignores null extreme and hostile clocks for the synthetic CVU Faker', function (): void {
    $clock = new class ('2026-11-12') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('CVU Faker must not inspect clocks.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('CVU Faker must not inspect timestamps.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('CVU Faker must not normalize clocks.');
        }
    };
    $expected = cvuFakerRows()[42]['value'];
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
        expect(Cvu::fake(seed: 42, now: $now)->compact())->toBe($expected);
    }
});

it('leaves global MT untouched for explicit CVU seeds and consumes one draw for null seeds', function (): void {
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(491738);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(491738);
        Cvu::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
        mt_srand(491738);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(491738);
        $raw = Cvu::fake(...$arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)->and($raw)->toBe(Cvu::fake(seed: $seed)->compact());
    }
});

it('protects CVU Faker parameters and refuses mistyped input before RNG consumption', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-cvu-faker-275918';
    try {
        $method = new ReflectionMethod(Cvu::class, 'fake');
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
                Cvu::fake(...$arguments);
                test()->fail('Mistyped CVU Faker input must throw.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Cvu::class));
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
