<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Global\Internal\IsmnFaker;
use Stdnum\Global\Ismn;
use Stdnum\Support\Random;

function ismnFakerFixture(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['algorithm'])->toBe('mulberry32')
        ->and($fixture['local_draws'])->toBe(7)->and($fixture['rows'])->toHaveCount(2008);

    return $fixture['rows'];
}

function requireIsmnFaker(): void
{
    expect(is_subclass_of(Ismn::class, Fakeable::class))->toBeTrue()->and(method_exists(Ismn::class, 'fake'))->toBeTrue();
}

function ismnFakerFullRemainder(#[SensitiveParameter] string $raw): int
{
    $sum = 0;
    foreach (str_split(strrev($raw)) as $position => $character) {
        $sum += (int) $character * ($position % 2 === 0 ? 1 : 3);
    }

    return $sum % 10;
}

it('matches independent ISMN seeds zero through 1999 with every control and bounded domain', function (): void {
    requireIsmnFaker();
    $controls = [];

    foreach (array_slice(ismnFakerFixture(), 0, 2000) as $seed => $row) {
        expect($row['seed'])->toBe($seed);
        $number = Ismn::fake(seed: $seed, now: new DateTimeImmutable('2026-11-10'));
        $raw = $number->compact();
        expect($number::class)->toBe(Ismn::class)->and($raw)->toBe($row['ismn'])
            ->and($raw)->toMatch('/\A97903[0-9]{8}\z/D')->and(ismnFakerFullRemainder($raw))->toBe(0)
            ->and(Ismn::fake(seed: $seed)->compact())->toBe($raw)
            ->and(Ismn::parse($raw)->compact())->toBe($raw)->and(Ismn::check($raw))->toBeNull();
        $controls[$raw[12]] = true;
    }
    ksort($controls);
    expect(implode('', array_keys($controls)))->toBe('0123456789');
});

it('preserves ISMN signed extreme uint32-equivalent positional and named seeds', function (): void {
    requireIsmnFaker();
    $rows = ismnFakerFixture();
    foreach (array_merge(array_slice($rows, 0, 2), [$rows[42]], array_slice($rows, 1999)) as $row) {
        $seed = $row['seed'];
        $now = new DateTimeImmutable('1800-01-01');
        expect(Ismn::fake($seed)->compact())->toBe($row['ismn'])
            ->and(Ismn::fake($seed, $now)->compact())->toBe($row['ismn'])
            ->and(Ismn::fake(now: $now, seed: $seed)->compact())->toBe($row['ismn'])
            ->and(Ismn::fake(seed: $seed & 0xFFFFFFFF)->compact())->toBe($row['ismn']);
    }
});

it('uses exactly seven local ISMN draws without retry or nested RNG', function (): void {
    requireIsmnFaker();
    expect(class_exists(IsmnFaker::class))->toBeTrue();
    foreach ([0, 42, 1999, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $rows = array_values(array_filter(ismnFakerFixture(), static fn (array $row): bool => $row['seed'] === $seed));
        expect($rows)->toHaveCount(1)->and($rows[0]['draws_u32'])->toHaveCount(7);
        $expected = new Random($seed);
        foreach ($rows[0]['draws_u32'] as $draw) {
            expect($expected->nextFloat())->toBe($draw / 4294967296);
        }
        $random = new Random($seed);
        expect(IsmnFaker::build($random))->toBe($rows[0]['ismn'])
            ->and($random->nextFloat())->toBe($expected->nextFloat());
    }
});

it('ignores ISMN null omitted supplied extreme and hostile clocks without reading them', function (): void {
    requireIsmnFaker();
    $expected = ismnFakerFixture()[42]['ismn'];
    $clock = new class ('2026-11-10') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('ISMN generation must not inspect a supplied clock.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('ISMN generation must not inspect a timestamp.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('ISMN generation must not normalize a supplied clock.');
        }
    };
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
        expect(Ismn::fake(seed: 42, now: $now)->compact())->toBe($expected);
    }
    expect(Ismn::fake(seed: 42)->compact())->toBe($expected);
});

it('preserves explicit ISMN global MT and consumes exactly one seed draw for null', function (): void {
    requireIsmnFaker();
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(418623);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(418623);
        Ismn::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
        mt_srand(418623);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(418623);
        $raw = Ismn::fake(...$arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)
            ->and($raw)->toBe(Ismn::fake(seed: $seed)->compact());
    }
});

it('protects exact ISMN Faker signatures and actual wrongly typed arguments', function (): void {
    requireIsmnFaker();
    $method = new ReflectionMethod(Ismn::class, 'fake');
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
    $marker = 'private-ismn-faker-26847091';
    try {
        foreach ([['seed' => [$marker]], ['now' => [$marker]]] as $arguments) {
            mt_srand(418623);
            $expected = mt_rand();
            mt_srand(418623);
            try {
                Ismn::fake(...$arguments);
                test()->fail('ISMN Faker must reject wrongly typed arguments.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Ismn::class && ($frame['function'] ?? '') === 'fake'));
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

it('records ISMN source and control constrained quality without allocation guarantees', function (): void {
    requireIsmnFaker();
    $manifest = json_decode(file_get_contents(dirname(__DIR__, 3).'/resources/registry/faker-quality.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $rows = array_values(array_filter($manifest['rows'], static fn (array $row): bool => $row['id'] === 'global.ismn'));
    expect($rows)->toHaveCount(1);
    $row = $rows[0];
    expect($row['class'])->toBe(Ismn::class)->and($row['fakeable'])->toBeTrue()
        ->and($row['quality_levels'])->toBe(['SOURCE_CONSTRAINED', 'CONTROL_CONSTRAINED'])
        ->and($row['formation_rules'])->toHaveCount(1)->and($row['control_rules'])->toHaveCount(1)
        ->and($row['control_applicability'])->toBe('ALL')->and($row['missing_generation_reason'])->toBeNull()
        ->and($row['control_rules'][0]['evidence_grade'])->toBe('SOURCED')
        ->and($row['rng']['algorithm'])->toBe('mulberry32')->and($row['rng']['seed_normalization'])->toBe('uint32')
        ->and($row['rng']['explicit_seed_global_draws'])->toBe(0)->and($row['rng']['null_seed_global_draws'])->toBe(1)
        ->and($row['rng']['local_draws'])->toBe('7')->and($row['clock']['policy'])->toBe('IGNORED')
        ->and($row['assignment'])->toBe([
            'issued' => false, 'unissued' => false, 'reserved' => false, 'unique' => false,
            'fictional' => false, 'holder_association' => false, 'current_status' => false,
        ]);
});

it('protects the supplied ISMN construction stream on helper misuse', function (): void {
    expect(class_exists(IsmnFaker::class))->toBeTrue();
    expect((new ReflectionMethod(IsmnFaker::class, 'build'))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-ismn-stream-826471';
    try {
        $error = null;
        try {
            IsmnFaker::build([$marker]);
        } catch (TypeError $caught) {
            $error = $caught;
        }
        expect($error)->toBeInstanceOf(TypeError::class)->and((string) $error)->not->toContain($marker);
        $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === IsmnFaker::class));
        expect($frames)->toHaveCount(1)->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
