<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Global\Internal\IsanFaker;
use Stdnum\Global\Internal\VisanFaker;
use Stdnum\Global\Isan;
use Stdnum\Global\Visan;
use Stdnum\Support\Random;

function isanFakerFixture(): array
{
    $data = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)->and($data['algorithm'])->toBe('mulberry32')
        ->and($data['local_draws'])->toBe(['isan' => 16, 'visan' => 24])
        ->and($data['digit_range'])->toBe([0, 15])->and($data['rows'])->toHaveCount(2008);

    return $data['rows'];
}

function isanIndependentControl(#[SensitiveParameter] string $body): string
{
    $alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $state = 36;
    foreach (str_split($body) as $digit) {
        $state = 2 * (($state + strpos($alphabet, $digit) - 1) % 36 + 1) % 37;
    }
    $matches = [];
    foreach (str_split($alphabet) as $value => $control) {
        if (2 * (($state + $value - 1) % 36 + 1) % 37 === 2) {
            $matches[] = $control;
        }
    }
    expect($matches)->toHaveCount(1);

    return $matches[0];
}

beforeEach(function (): void {
    foreach ([Isan::class, Visan::class] as $class) {
        expect(is_subclass_of($class, Fakeable::class))->toBeTrue()->and(method_exists($class, 'fake'))->toBeTrue();
    }
});

it('matches independent ISAN and V-ISAN seeds without relying on a Faker validator roundtrip', function (): void {
    $controls = ['isan' => [], 'visan' => []];
    foreach (isanFakerFixture() as $row) {
        foreach (['isan' => Isan::class, 'visan' => Visan::class] as $key => $class) {
            $number = $class::fake(seed: $row['seed'], now: new DateTimeImmutable('2026-11-10'));
            $raw = $number->compact();
            $body = substr($raw, 0, 16).($key === 'visan' ? substr($raw, 17, 8) : '');
            expect($number::class)->toBe($class)->and($raw)->toBe($row[$key])
                ->and(substr($raw, 0, 16))->toMatch('/\A[0-9A-F]{16}\z/D')
                ->and($raw[16])->toBe(isanIndependentControl(substr($raw, 0, 16)))
                ->and($class::fake(seed: $row['seed'])->compact())->toBe($raw)
                ->and($class::parse($raw)->compact())->toBe($raw)->and($class::check($raw))->toBeNull();
            if ($key === 'visan') {
                expect(substr($raw, 17, 8))->toMatch('/\A[0-9A-F]{8}\z/D')
                    ->and($raw[25])->toBe(isanIndependentControl($body));
            }
            $controls[$key][$raw[$key === 'isan' ? 16 : 25]] = true;
        }
    }
    foreach ($controls as $seen) {
        ksort($seen);
        expect(implode('', array_keys($seen)))->toBe('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ');
    }
});

it('consumes exactly sixteen or twenty four local draws without a retry or nested seed stream', function (): void {
    foreach ([0, 42, 1999, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $row = array_values(array_filter(isanFakerFixture(), static fn (array $row): bool => $row['seed'] === $seed))[0];
        foreach ([['isan', IsanFaker::class, 16], ['visan', VisanFaker::class, 24]] as [$key, $helper, $draws]) {
            expect(class_exists($helper))->toBeTrue();
            $reference = new Random($seed);
            for ($index = 0; $index < $draws; $index++) {
                expect($reference->nextFloat())->toBe($row['draws_u32'][$index] / 4294967296);
            }
            $actual = new Random($seed);
            expect($helper::build($actual))->toBe($row[$key])->and($actual->nextFloat())->toBe($reference->nextFloat());
        }
    }
});

it('preserves signed extreme uint32 positional and named seed mapping for both audiovisual types', function (): void {
    $rows = isanFakerFixture();
    foreach (array_merge(array_slice($rows, 0, 2), [$rows[42]], array_slice($rows, 1999)) as $row) {
        foreach (['isan' => Isan::class, 'visan' => Visan::class] as $key => $class) {
            $now = new DateTimeImmutable('1800-01-01');
            expect($class::fake($row['seed'])->compact())->toBe($row[$key])
                ->and($class::fake($row['seed'], $now)->compact())->toBe($row[$key])
                ->and($class::fake(now: $now, seed: $row['seed'])->compact())->toBe($row[$key])
                ->and($class::fake(seed: $row['seed'] & 0xFFFFFFFF)->compact())->toBe($row[$key]);
        }
    }
});

it('ignores supplied null extreme and hostile clocks for both audiovisual fakers', function (): void {
    $clock = new class ('2026-11-10') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('Audiovisual Faker must not inspect clocks.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('Audiovisual Faker must not inspect timestamps.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('Audiovisual Faker must not normalize clocks.');
        }
    };
    $row = isanFakerFixture()[42];
    foreach (['isan' => Isan::class, 'visan' => Visan::class] as $key => $class) {
        foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
            expect($class::fake(seed: 42, now: $now)->compact())->toBe($row[$key]);
        }
        expect($class::fake(seed: 42)->compact())->toBe($row[$key]);
    }
});

it('leaves global MT untouched with explicit audiovisual seeds and draws once for null seeds', function (): void {
    foreach ([Isan::class, Visan::class] as $class) {
        foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
            mt_srand(491738);
            $expected = [mt_rand(), mt_rand(), mt_rand()];
            mt_srand(491738);
            $class::fake(seed: $seed);
            expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
        }
        foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
            mt_srand(491738);
            $seed = mt_rand(0, 0x7FFFFFFF);
            $expected = [mt_rand(), mt_rand(), mt_rand()];
            mt_srand(491738);
            $raw = $class::fake(...$arguments)->compact();
            expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)->and($raw)->toBe($class::fake(seed: $seed)->compact());
        }
    }
});

it('protects exact audiovisual Faker signatures and wrongly typed argument traces', function (): void {
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-audiovisual-faker-126791';
    try {
        foreach ([Isan::class, Visan::class] as $class) {
            $method = new ReflectionMethod($class, 'fake');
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
                    $class::fake(...$arguments);
                    test()->fail('Wrongly typed audiovisual Faker input must throw.');
                } catch (TypeError $error) {
                    expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                    $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === $class));
                    expect($frames)->toHaveCount(1);
                    foreach ($frames[0]['args'] as $argument) {
                        expect($argument)->toBeInstanceOf(SensitiveParameterValue::class);
                    }
                }
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
