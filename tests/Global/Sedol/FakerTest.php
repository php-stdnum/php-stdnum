<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Global\InvalidSedolException;
use Stdnum\Global\Sedol;

function sedolFakerRows(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['algorithm'])->toBe('mulberry32')
        ->and($fixture['draws'])->toBe(6)->and($fixture['rows'])->toHaveCount(72);

    return $fixture['rows'];
}

beforeEach(function (): void {
    expect(class_exists(Sedol::class))->toBeTrue();
});

it('matches independent modern SEDOL seed expectations and full code congruences', function (): void {
    // This explicit official table never calls the production checksum helper.
    $values = array_combine(str_split('0123456789'), range(0, 9)) + [
        'B' => 11, 'C' => 12, 'D' => 13, 'F' => 15, 'G' => 16, 'H' => 17, 'J' => 19,
        'K' => 20, 'L' => 21, 'M' => 22, 'N' => 23, 'P' => 25, 'Q' => 26, 'R' => 27,
        'S' => 28, 'T' => 29, 'V' => 31, 'W' => 32, 'X' => 33, 'Y' => 34, 'Z' => 35,
    ];
    expect(is_subclass_of(Sedol::class, Fakeable::class))->toBeTrue();
    $controls = [];
    foreach (sedolFakerRows() as $row) {
        try {
            $number = Sedol::fake(seed: $row['seed']);
        } catch (InvalidSedolException|InvalidArgumentException $refusal) {
            $number = $refusal;
        }
        expect($number)->toBeInstanceOf(Sedol::class);
        $raw = $number->compact();
        expect($number::class)->toBe(Sedol::class)->and($raw)->toBe($row['value'])
            ->and(strlen($raw))->toBe(7)->and(str_contains('BCDFGHJKLMNPQRSTVWXYZ', $raw[0]))->toBeTrue()
            ->and($number->getBody())->toBe(substr($row['value'], 0, 6))->and($number->getCheckDigit())->toBe($row['value'][6]);
        foreach (str_split(substr($raw, 1, 5)) as $character) {
            expect(array_key_exists($character, $values))->toBeTrue();
        }
        $total = $values[$raw[0]] + $values[$raw[2]] + (int) $raw[6]
            + 3 * ($values[$raw[1]] + $values[$raw[4]]) + 7 * $values[$raw[3]] + 9 * $values[$raw[5]];
        expect($total % 10)->toBe(0);
        $controls[$raw[6]] = true;
    }
    ksort($controls);
    expect(array_keys($controls))->toBe(range(0, 9));
});

it('preserves signed uint32 equivalent named and positional SEDOL seeds', function (): void {
    $rows = sedolFakerRows();
    foreach (array_merge(array_slice($rows, 0, 2), [$rows[42]], array_slice($rows, 63)) as $row) {
        $now = new DateTimeImmutable('1800-01-01');
        expect(Sedol::fake($row['seed'])->compact())->toBe($row['value'])
            ->and(Sedol::fake($row['seed'], $now)->compact())->toBe($row['value'])
            ->and(Sedol::fake(now: $now, seed: $row['seed'])->compact())->toBe($row['value'])
            ->and(Sedol::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact())->toBe($row['value']);
    }
});

it('ignores null extreme and hostile clocks for synthetic SEDOL generation', function (): void {
    $clock = new class ('2026-11-12') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('SEDOL Faker must not inspect clocks.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('SEDOL Faker must not inspect timestamps.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('SEDOL Faker must not normalize clocks.');
        }
    };
    $expected = sedolFakerRows()[42]['value'];
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
        expect(Sedol::fake(seed: 42, now: $now)->compact())->toBe($expected);
    }
});

it('leaves global MT untouched for explicit SEDOL seeds and consumes exactly one null seed draw', function (): void {
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(491738);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(491738);
        Sedol::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
        mt_srand(491738);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(491738);
        $raw = Sedol::fake(...$arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)->and($raw)->toBe(Sedol::fake(seed: $seed)->compact());
    }
});

it('protects SEDOL Faker parameters and refuses mistyped input before RNG consumption', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-sedol-faker-275918';
    try {
        $method = new ReflectionMethod(Sedol::class, 'fake');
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
                Sedol::fake(...$arguments);
                test()->fail('Mistyped SEDOL Faker input must throw.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Sedol::class));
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
