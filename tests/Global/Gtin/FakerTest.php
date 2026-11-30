<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Global\Gtin12;
use Stdnum\Global\Gtin13;
use Stdnum\Global\Gtin14;
use Stdnum\Global\Gtin8;
use Stdnum\Global\Internal\GtinFaker;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Support\Random;

function requireGtinFaker(string $class): void
{
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue()
        ->and(method_exists($class, 'fake'))->toBeTrue();
}

function gtinFakerFixture(int $width): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['algorithm'])->toBe('mulberry32')
        ->and(array_column($fixture['cases'], 'width'))->toBe([8, 12, 13, 14]);
    $rows = array_values(array_filter($fixture['cases'], static fn (array $case): bool => $case['width'] === $width));
    expect($rows)->toHaveCount(1)->and($rows[0]['rows'])->toHaveCount(2008)
        ->and($rows[0]['local_draws'])->toBe($width - 1)
        ->and($rows[0]['indicator_domain'])->toBe($width === 14 ? [1, 8] : null);

    return $rows[0];
}

function gtinFakerIndependentSum(#[SensitiveParameter] string $value): int
{
    $digits = str_split($value);
    $even = [];
    $odd = [];
    foreach ($digits as $index => $digit) {
        if ((count($digits) - $index) % 2 === 0) {
            $even[] = (int) $digit;
        } else {
            $odd[] = (int) $digit;
        }
    }

    return array_sum($even) * 3 + array_sum($odd);
}

it('matches all independently frozen GTIN Faker seeds zero through 1999', function (int $width, string $class): void {
    requireGtinFaker($class);
    $fixture = gtinFakerFixture($width);
    $controls = [];
    $firstDigits = [];
    foreach (array_slice($fixture['rows'], 0, 2000) as $seed => [$storedSeed, $expected]) {
        expect($storedSeed)->toBe($seed);
        $number = $class::fake(seed: $seed, now: new DateTimeImmutable('2026-11-09'));
        $raw = $number->compact();
        expect($number::class)->toBe($class)->and($raw)->toBe($expected)
            ->and(strlen($raw))->toBe($width)->and(preg_match('/\A[0-9]+\z/D', $raw))->toBe(1)
            ->and(gtinFakerIndependentSum($raw) % 10)->toBe(0)
            ->and($class::fake(seed: $seed)->compact())->toBe($expected)
            ->and($class::parse($raw)->compact())->toBe($raw)->and($class::check($raw))->toBeNull();
        $controls[substr($raw, -1)] = true;
        $firstDigits[$raw[0]] = true;
    }
    ksort($controls);
    ksort($firstDigits);
    expect(implode('', array_keys($controls)))->toBe('0123456789')
        ->and(implode('', array_keys($firstDigits)))->toBe($width === 14 ? '12345678' : '0123456789');
})->with([[8, Gtin8::class], [12, Gtin12::class], [13, Gtin13::class], [14, Gtin14::class]]);

it('preserves signed extreme uint32 normalized and exact positional GTIN seeds', function (int $width, string $class): void {
    requireGtinFaker($class);
    $fixture = gtinFakerFixture($width);
    $rows = array_merge(array_slice($fixture['rows'], 0, 2), [$fixture['rows'][42]], array_slice($fixture['rows'], 1999));
    foreach ($rows as [$seed, $expected]) {
        $now = new DateTimeImmutable('1800-01-01');
        expect($class::fake($seed)->compact())->toBe($expected)
            ->and($class::fake($seed, $now)->compact())->toBe($expected)
            ->and($class::fake(now: $now, seed: $seed)->compact())->toBe($expected)
            ->and($class::fake(seed: $seed & 0xFFFFFFFF)->compact())->toBe($expected);
    }
})->with([[8, Gtin8::class], [12, Gtin12::class], [13, Gtin13::class], [14, Gtin14::class]]);

it('consumes exactly one local decimal draw per GTIN body position', function (int $width, string $class): void {
    requireGtinFaker($class);
    expect(class_exists(GtinFaker::class))->toBeTrue();
    $fixture = gtinFakerFixture($width);
    foreach ([0, 42, 1999, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $expectedRows = array_values(array_filter($fixture['rows'], static fn (array $row): bool => $row[0] === $seed));
        expect($expectedRows)->toHaveCount(1);
        $expectedRandom = new Random($seed);
        for ($index = 0; $index < $width - 1; $index++) {
            $expectedRandom->nextFloat();
        }
        $random = new Random($seed);
        expect(GtinFaker::build($width, $random))->toBe($expectedRows[0][1])
            ->and($random->nextFloat())->toBe($expectedRandom->nextFloat());
    }
})->with([[8, Gtin8::class], [12, Gtin12::class], [13, Gtin13::class], [14, Gtin14::class]]);

it('refuses unsupported GTIN construction widths before touching the supplied stream', function (): void {
    expect(class_exists(GtinFaker::class))->toBeTrue();
    foreach ([0, 7, 9, 11, 15, -1, PHP_INT_MIN, PHP_INT_MAX] as $width) {
        $random = new Random(42);
        $unchanged = new Random(42);
        expect(fn () => GtinFaker::build($width, $random))->toThrow(InvalidArgumentException::class);
        expect($random->nextFloat())->toBe($unchanged->nextFloat());
    }
});

it('ignores omitted null supplied extreme and uninspectable GTIN clocks', function (int $width, string $class): void {
    requireGtinFaker($class);
    $expected = gtinFakerFixture($width)['rows'][42][1];
    $clock = new class ('2026-11-09') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('GTIN generation must not format its supplied clock.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('GTIN generation must not inspect its supplied timestamp.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('GTIN generation must not normalize its supplied clock.');
        }
    };
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
        expect($class::fake(seed: 42, now: $now)->compact())->toBe($expected);
    }
    expect($class::fake(seed: 42)->compact())->toBe($expected);
})->with([[8, Gtin8::class], [12, Gtin12::class], [13, Gtin13::class], [14, Gtin14::class]]);

it('preserves global MT with explicit GTIN seeds and takes exactly one draw for null seeds', function (int $width, string $class): void {
    requireGtinFaker($class);
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(418623);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(418623);
        $class::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
        mt_srand(418623);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(418623);
        $raw = $class::fake(...$arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)
            ->and($raw)->toBe($class::fake(seed: $seed)->compact());
    }
})->with([[8, Gtin8::class], [12, Gtin12::class], [13, Gtin13::class], [14, Gtin14::class]]);

it('protects both GTIN Faker typed arguments and preserves the optional public signature', function (int $width, string $class): void {
    requireGtinFaker($class);
    $method = new ReflectionMethod($class, 'fake');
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
    $marker = 'private-gtin-faker-26847091';
    try {
        foreach ([['seed' => [$marker]], ['now' => [$marker]]] as $arguments) {
            mt_srand(418623);
            $expected = mt_rand();
            mt_srand(418623);
            try {
                $class::fake(...$arguments);
                test()->fail('GTIN Faker refuses wrongly typed arguments.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === $class && ($frame['function'] ?? '') === 'fake'));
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
})->with([[8, Gtin8::class], [12, Gtin12::class], [13, Gtin13::class], [14, Gtin14::class]]);

it('states exact GTIN control dimensions while withholding issuer-allocation guarantees', function (int $width, string $class): void {
    requireGtinFaker($class);
    $manifest = json_decode(file_get_contents(dirname(__DIR__, 3).'/resources/registry/faker-quality.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $rows = array_values(array_filter($manifest['rows'], static fn (array $row): bool => $row['id'] === 'global.gtin'.$width));
    expect($rows)->toHaveCount(1);
    $row = $rows[0];
    expect($row['class'])->toBe($class)->and($row['fakeable'])->toBeTrue()
        ->and($row['quality_levels'])->toBe($width === 14 ? ['SOURCE_CONSTRAINED', 'CONTROL_CONSTRAINED'] : ['CONTROL_CONSTRAINED'])
        ->and($row['formation_rules'])->toHaveCount($width === 14 ? 1 : 0)->and($row['control_rules'])->toHaveCount(1)
        ->and($row['control_applicability'])->toBe('ALL')->and($row['missing_generation_reason'])->toBeNull()
        ->and($row['control_rules'][0]['evidence_grade'])->toBe('SOURCED')
        ->and($row['rng']['algorithm'])->toBe('mulberry32')->and($row['rng']['seed_normalization'])->toBe('uint32')
        ->and($row['rng']['explicit_seed_global_draws'])->toBe(0)->and($row['rng']['null_seed_global_draws'])->toBe(1)
        ->and($row['rng']['local_draws'])->toBe((string) ($width - 1))
        ->and($row['clock']['policy'])->toBe('IGNORED')
        ->and($row['assignment'])->toBe([
            'issued' => false, 'unissued' => false, 'reserved' => false, 'unique' => false,
            'fictional' => false, 'holder_association' => false, 'current_status' => false,
        ]);
    $number = $class::fake(seed: 42);
    $presenter = new IdentifierPresenter();
    $raw = $number->compact();
    expect($presenter->present($number))->toBe($raw)
        ->and($presenter->present($number, 'masked'))->toBe($raw[0].str_repeat('*', $width - 2).substr($raw, -1))
        ->not->toBe($raw)->and($presenter->present($number, 'canonical'))->toBe($raw);
})->with([[8, Gtin8::class], [12, Gtin12::class], [13, Gtin13::class], [14, Gtin14::class]]);

it('protects both misused GTIN construction helper arguments in actual TypeError traces', function (string $argument): void {
    expect(class_exists(GtinFaker::class))->toBeTrue();
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-helper-gtin-95200002';
    $arguments = $argument === 'width' ? [$marker, new Random(42)] : [8, [$marker]];
    try {
        $error = null;
        try {
            GtinFaker::build(...$arguments);
        } catch (TypeError $caught) {
            $error = $caught;
        }
        expect($error)->toBeInstanceOf(TypeError::class);
        $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === GtinFaker::class && ($frame['function'] ?? '') === 'build'));
        expect($frames)->toHaveCount(1);
        foreach ($frames[0]['args'] as $captured) {
            expect($captured)->toBeInstanceOf(SensitiveParameterValue::class);
        }
        expect((string) $error)->not->toContain($marker);
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
})->with(['width', 'rng']);
