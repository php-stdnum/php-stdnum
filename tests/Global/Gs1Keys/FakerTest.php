<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Global\Gln;
use Stdnum\Global\Internal\Gs1KeyFaker;
use Stdnum\Global\Sscc;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Support\Random;

function requireGs1KeyFaker(string $class): void
{
    expect(is_subclass_of($class, Fakeable::class))->toBeTrue()
        ->and(method_exists($class, 'fake'))->toBeTrue();
}

function gs1KeyFakerFixture(int $width): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['algorithm'])->toBe('mulberry32')
        ->and(array_column($fixture['cases'], 'width'))->toBe([13, 18]);
    $rows = array_values(array_filter($fixture['cases'], static fn (array $case): bool => $case['width'] === $width));
    expect($rows)->toHaveCount(1)->and($rows[0]['rows'])->toHaveCount(2008)
        ->and($rows[0]['local_draws'])->toBe($width - 1);

    return $rows[0];
}

function gs1KeyFakerIndependentSum(#[SensitiveParameter] string $value): int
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

it('matches all independently frozen GS1 key Faker seeds zero through 1999', function (int $width, string $class): void {
    requireGs1KeyFaker($class);
    $fixture = gs1KeyFakerFixture($width);
    $controls = [];
    $firstDigits = [];
    foreach (array_slice($fixture['rows'], 0, 2000) as $seed => [$storedSeed, $expected]) {
        expect($storedSeed)->toBe($seed);
        $number = $class::fake(seed: $seed, now: new DateTimeImmutable('2026-11-09'));
        $raw = $number->compact();
        expect($number::class)->toBe($class)->and($raw)->toBe($expected)
            ->and(strlen($raw))->toBe($width)->and(preg_match('/\A[0-9]+\z/D', $raw))->toBe(1)
            ->and(gs1KeyFakerIndependentSum($raw) % 10)->toBe(0)
            ->and($class::fake(seed: $seed)->compact())->toBe($expected)
            ->and($class::parse($raw)->compact())->toBe($raw)->and($class::check($raw))->toBeNull();
        $controls[substr($raw, -1)] = true;
        $firstDigits[$raw[0]] = true;
    }
    ksort($controls);
    ksort($firstDigits);
    expect(implode('', array_keys($controls)))->toBe('0123456789')
        ->and(implode('', array_keys($firstDigits)))->toBe('0123456789');
})->with([[13, Gln::class], [18, Sscc::class]]);

it('preserves signed extreme uint32 normalized and exact positional GS1 key seeds', function (int $width, string $class): void {
    requireGs1KeyFaker($class);
    $fixture = gs1KeyFakerFixture($width);
    $rows = array_merge(array_slice($fixture['rows'], 0, 2), [$fixture['rows'][42]], array_slice($fixture['rows'], 1999));
    foreach ($rows as [$seed, $expected]) {
        $now = new DateTimeImmutable('1800-01-01');
        expect($class::fake($seed)->compact())->toBe($expected)
            ->and($class::fake($seed, $now)->compact())->toBe($expected)
            ->and($class::fake(now: $now, seed: $seed)->compact())->toBe($expected)
            ->and($class::fake(seed: $seed & 0xFFFFFFFF)->compact())->toBe($expected);
    }
})->with([[13, Gln::class], [18, Sscc::class]]);

it('consumes exactly one local decimal draw per GS1 key body position', function (int $width, string $class): void {
    requireGs1KeyFaker($class);
    expect(class_exists(Gs1KeyFaker::class))->toBeTrue();
    $fixture = gs1KeyFakerFixture($width);
    foreach ([0, 42, 1999, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $expectedRows = array_values(array_filter($fixture['rows'], static fn (array $row): bool => $row[0] === $seed));
        expect($expectedRows)->toHaveCount(1);
        $expectedRandom = new Random($seed);
        for ($index = 0; $index < $width - 1; $index++) {
            $expectedRandom->nextFloat();
        }
        $random = new Random($seed);
        expect(Gs1KeyFaker::build($width, $random))->toBe($expectedRows[0][1])
            ->and($random->nextFloat())->toBe($expectedRandom->nextFloat());
    }
})->with([[13, Gln::class], [18, Sscc::class]]);

it('refuses unsupported GS1 key construction widths before touching the supplied stream', function (): void {
    expect(class_exists(Gs1KeyFaker::class))->toBeTrue();
    foreach ([0, 7, 8, 9, 11, 12, 14, 15, 17, 19, -1, PHP_INT_MIN, PHP_INT_MAX] as $width) {
        $random = new Random(42);
        $unchanged = new Random(42);
        expect(fn () => Gs1KeyFaker::build($width, $random))->toThrow(InvalidArgumentException::class);
        expect($random->nextFloat())->toBe($unchanged->nextFloat());
    }
});

it('ignores omitted null supplied extreme and uninspectable GS1 key clocks', function (int $width, string $class): void {
    requireGs1KeyFaker($class);
    $expected = gs1KeyFakerFixture($width)['rows'][42][1];
    $clock = new class ('2026-11-09') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('GS1 key generation must not format its supplied clock.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('GS1 key generation must not inspect its supplied timestamp.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('GS1 key generation must not normalize its supplied clock.');
        }
    };
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
        expect($class::fake(seed: 42, now: $now)->compact())->toBe($expected);
    }
    expect($class::fake(seed: 42)->compact())->toBe($expected);
})->with([[13, Gln::class], [18, Sscc::class]]);

it('preserves global MT with explicit GS1 key seeds and takes exactly one draw for null seeds', function (int $width, string $class): void {
    requireGs1KeyFaker($class);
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
})->with([[13, Gln::class], [18, Sscc::class]]);

it('protects both GS1 key Faker typed arguments and preserves the optional public signature', function (int $width, string $class): void {
    requireGs1KeyFaker($class);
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
    $marker = 'private-gs1Key-faker-26847091';
    try {
        foreach ([['seed' => [$marker]], ['now' => [$marker]]] as $arguments) {
            mt_srand(418623);
            $expected = mt_rand();
            mt_srand(418623);
            try {
                $class::fake(...$arguments);
                test()->fail('GS1 key Faker refuses wrongly typed arguments.');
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
})->with([[13, Gln::class], [18, Sscc::class]]);

it('states exact GS1 key control dimensions while withholding issuer-allocation guarantees', function (int $width, string $class): void {
    requireGs1KeyFaker($class);
    $manifest = json_decode(file_get_contents(dirname(__DIR__, 3).'/resources/registry/faker-quality.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $rows = array_values(array_filter($manifest['rows'], static fn (array $row): bool => $row['id'] === ($width === 13 ? 'global.gln' : 'global.sscc')));
    expect($rows)->toHaveCount(1);
    $row = $rows[0];
    expect($row['class'])->toBe($class)->and($row['fakeable'])->toBeTrue()
        ->and($row['quality_levels'])->toBe(['CONTROL_CONSTRAINED'])
        ->and($row['formation_rules'])->toHaveCount(0)->and($row['control_rules'])->toHaveCount(1)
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
})->with([[13, Gln::class], [18, Sscc::class]]);

it('protects both misused GS1 key construction helper arguments in actual TypeError traces', function (string $argument): void {
    expect(class_exists(Gs1KeyFaker::class))->toBeTrue();
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-helper-gs1Key-95200002';
    $arguments = $argument === 'width' ? [$marker, new Random(42)] : [13, [$marker]];
    try {
        $error = null;
        try {
            Gs1KeyFaker::build(...$arguments);
        } catch (TypeError $caught) {
            $error = $caught;
        }
        expect($error)->toBeInstanceOf(TypeError::class);
        $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Gs1KeyFaker::class && ($frame['function'] ?? '') === 'build'));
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
