<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BE\Internal\OgmVcsFaker;
use Stdnum\BE\OgmVcs;
use Stdnum\Contract\Fakeable;
use Stdnum\Support\Random;

function ogmFakerRows(): array
{
    $data = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)->and($data['algorithm'])->toBe('mulberry32')->and($data['rows'])->toHaveCount(208);

    return $data['rows'];
}

it('matches independent OGM arbitrary integer controls and mulberry32 seed cases', function (): void {
    try {
        expect(is_subclass_of(OgmVcs::class, Fakeable::class))->toBeTrue();
        $characters = array_fill(0, 10, []);
        foreach (ogmFakerRows() as $row) {
            $number = OgmVcs::fake(seed: $row['seed']);
            expect($number::class)->toBe(OgmVcs::class)->and($number->compact())->toBe($row['value'])
                ->and($number->getReference())->toBe(substr($row['value'], 0, 10))->and($number->getCheckDigits())->toBe(substr($row['value'], 10));
            for ($position = 0; $position < 10; $position++) {
                $characters[$position][$row['value'][$position]] = true;
            }
        }
        foreach ($characters as $seen) {
            ksort($seen);
            expect(array_keys($seen))->toBe(range(0, 9));
        }
    } catch (Throwable $error) {
        if ($error instanceof PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Source-qualified OGM success must not throw: '.$error::class.': '.$error->getMessage());
    }
});

it('consumes precisely ten numeric OGM draws without nested seeds or retries', function (): void {
    try {
        $rows = ogmFakerRows();
        foreach ([0, 1, 42, 199, 200, 206, 207] as $index) {
            $row = $rows[$index];
            $reference = new Random($row['seed']);
            foreach ($row['draws_u32'] as $word) {
                expect($reference->nextFloat())->toBe($word / 4294967296);
            }
            $actual = new Random($row['seed']);
            expect(OgmVcsFaker::build($actual))->toBe($row['value'])->and($actual->nextFloat())->toBe($row['next_u32'] / 4294967296)
                ->and($reference->nextFloat())->toBe($row['next_u32'] / 4294967296);
        }
    } catch (Throwable $error) {
        if ($error instanceof PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Source-qualified OGM success must not throw: '.$error::class.': '.$error->getMessage());
    }
});

it('preserves OGM signed uint32 equivalent named and positional seed behavior', function (): void {
    try {
        $rows = ogmFakerRows();
        foreach (array_merge(array_slice($rows, 0, 2), [$rows[42]], array_slice($rows, 199)) as $row) {
            $now = new DateTimeImmutable('1800-01-01');
            expect(OgmVcs::fake($row['seed'])->compact())->toBe($row['value'])
                ->and(OgmVcs::fake($row['seed'], $now)->compact())->toBe($row['value'])
                ->and(OgmVcs::fake(now: $now, seed: $row['seed'])->compact())->toBe($row['value'])
                ->and(OgmVcs::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact())->toBe($row['value']);
        }
    } catch (Throwable $error) {
        if ($error instanceof PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Source-qualified OGM success must not throw: '.$error::class.': '.$error->getMessage());
    }
});

it('ignores OGM null extreme and hostile clocks without inspecting them', function (): void {
    try {
        $clock = new class ('2026-11-12') extends DateTimeImmutable {
            public function format(string $format): string
            {
                throw new LogicException('OGM Faker must not inspect clocks.');
            }

            public function getTimestamp(): int
            {
                throw new LogicException('OGM Faker must not inspect timestamps.');
            }

            public function setTimezone(DateTimeZone $timezone): static
            {
                throw new LogicException('OGM Faker must not normalize clocks.');
            }
        };
        $expected = ogmFakerRows()[42]['value'];
        foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
            expect(OgmVcs::fake(seed: 42, now: $now)->compact())->toBe($expected);
        }
    } catch (Throwable $error) {
        if ($error instanceof PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Source-qualified OGM success must not throw: '.$error::class.': '.$error->getMessage());
    }
});

it('leaves global MT untouched for explicit OGM seeds and consumes one global draw for null seeds', function (): void {
    try {
        foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
            mt_srand(491738);
            $expected = [mt_rand(), mt_rand(), mt_rand()];
            mt_srand(491738);
            OgmVcs::fake(seed: $seed);
            expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
        }
        foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
            mt_srand(491738);
            $seed = mt_rand(0, 0x7FFFFFFF);
            $expected = [mt_rand(), mt_rand(), mt_rand()];
            mt_srand(491738);
            $raw = OgmVcs::fake(...$arguments)->compact();
            expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)->and($raw)->toBe(OgmVcs::fake(seed: $seed)->compact());
        }
    } catch (Throwable $error) {
        if ($error instanceof PHPUnit\Framework\AssertionFailedError) {
            throw $error;
        }
        test()->fail('Source-qualified OGM success must not throw: '.$error::class.': '.$error->getMessage());
    }
});

it('protects the OGM Faker signature and mistyped arguments before RNG consumption', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-ogm-faker-275918';
    try {
        $method = new ReflectionMethod(OgmVcs::class, 'fake');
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
                OgmVcs::fake(...$arguments);
                test()->fail('Mistyped OGM Faker argument must throw.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === OgmVcs::class));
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
