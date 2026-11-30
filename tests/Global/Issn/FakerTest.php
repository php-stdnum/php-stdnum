<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Global\Internal\IssnFaker;
use Stdnum\Global\Issn;
use Stdnum\Support\Random;

function issnFakerFixture(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['algorithm'])->toBe('mulberry32')
        ->and($fixture['local_draws'])->toBe(7)->and($fixture['rows'])->toHaveCount(2008);

    return $fixture['rows'];
}

function requireIssnFaker(): void
{
    expect(is_subclass_of(Issn::class, Fakeable::class))->toBeTrue()->and(method_exists(Issn::class, 'fake'))->toBeTrue();
}

function issnFakerFullRemainder(#[SensitiveParameter] string $raw): int
{
    $running = 0;
    $total = 0;
    foreach (str_split($raw) as $character) {
        $running += $character === 'X' ? 10 : (int) $character;
        $total += $running;
    }

    return $total % 11;
}

it('matches independent ISSN seeds zero through 1999 with every control and bounded domain', function (): void {
    requireIssnFaker();
    $controls = [];
    $initials = [];
    foreach (array_slice(issnFakerFixture(), 0, 2000) as $seed => $row) {
        expect($row['seed'])->toBe($seed);
        $number = Issn::fake(seed: $seed, now: new DateTimeImmutable('2026-11-10'));
        $raw = $number->compact();
        expect($number::class)->toBe(Issn::class)->and($raw)->toBe($row['issn'])
            ->and($raw)->toMatch('/\A[0-8][0-9]{6}[0-9X]\z/D')->and(issnFakerFullRemainder($raw))->toBe(0)
            ->and(Issn::fake(seed: $seed)->compact())->toBe($raw)
            ->and(Issn::parse($raw)->compact())->toBe($raw)->and(Issn::check($raw))->toBeNull();
        $controls[$raw[7]] = true;
        $initials[$raw[0]] = true;
    }
    ksort($controls);
    ksort($initials);
    expect(implode('', array_keys($controls)))->toBe('0123456789X')
        ->and(implode('', array_keys($initials)))->toBe('012345678');
});

it('preserves ISSN signed extreme uint32-equivalent positional and named seeds', function (): void {
    requireIssnFaker();
    $rows = issnFakerFixture();
    foreach (array_merge(array_slice($rows, 0, 2), [$rows[42]], array_slice($rows, 1999)) as $row) {
        $seed = $row['seed'];
        $now = new DateTimeImmutable('1800-01-01');
        expect(Issn::fake($seed)->compact())->toBe($row['issn'])
            ->and(Issn::fake($seed, $now)->compact())->toBe($row['issn'])
            ->and(Issn::fake(now: $now, seed: $seed)->compact())->toBe($row['issn'])
            ->and(Issn::fake(seed: $seed & 0xFFFFFFFF)->compact())->toBe($row['issn']);
    }
});

it('uses exactly seven local ISSN draws without retry or nested RNG', function (): void {
    requireIssnFaker();
    expect(class_exists(IssnFaker::class))->toBeTrue();
    foreach ([0, 42, 1999, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $rows = array_values(array_filter(issnFakerFixture(), static fn (array $row): bool => $row['seed'] === $seed));
        expect($rows)->toHaveCount(1)->and($rows[0]['draws_u32'])->toHaveCount(7);
        $expected = new Random($seed);
        foreach ($rows[0]['draws_u32'] as $draw) {
            expect($expected->nextFloat())->toBe($draw / 4294967296);
        }
        $random = new Random($seed);
        expect(IssnFaker::build($random))->toBe($rows[0]['issn'])
            ->and($random->nextFloat())->toBe($expected->nextFloat());
    }
});

it('ignores ISSN null omitted supplied extreme and hostile clocks without reading them', function (): void {
    requireIssnFaker();
    $expected = issnFakerFixture()[42]['issn'];
    $clock = new class ('2026-11-10') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('ISSN generation must not inspect a supplied clock.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('ISSN generation must not inspect a timestamp.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('ISSN generation must not normalize a supplied clock.');
        }
    };
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
        expect(Issn::fake(seed: 42, now: $now)->compact())->toBe($expected);
    }
    expect(Issn::fake(seed: 42)->compact())->toBe($expected);
});

it('preserves explicit ISSN global MT and consumes exactly one seed draw for null', function (): void {
    requireIssnFaker();
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(418623);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(418623);
        Issn::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
        mt_srand(418623);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(418623);
        $raw = Issn::fake(...$arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)
            ->and($raw)->toBe(Issn::fake(seed: $seed)->compact());
    }
});

it('protects exact ISSN Faker signatures and actual wrongly typed arguments', function (): void {
    requireIssnFaker();
    $method = new ReflectionMethod(Issn::class, 'fake');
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
    $marker = 'private-issn-faker-26847091';
    try {
        foreach ([['seed' => [$marker]], ['now' => [$marker]]] as $arguments) {
            mt_srand(418623);
            $expected = mt_rand();
            mt_srand(418623);
            try {
                Issn::fake(...$arguments);
                test()->fail('ISSN Faker must reject wrongly typed arguments.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Issn::class && ($frame['function'] ?? '') === 'fake'));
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

it('records only ISSN control constrained quality without allocation guarantees', function (): void {
    requireIssnFaker();
    $manifest = json_decode(file_get_contents(dirname(__DIR__, 3).'/resources/registry/faker-quality.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $rows = array_values(array_filter($manifest['rows'], static fn (array $row): bool => $row['id'] === 'global.issn'));
    expect($rows)->toHaveCount(1);
    $row = $rows[0];
    expect($row['class'])->toBe(Issn::class)->and($row['fakeable'])->toBeTrue()
        ->and($row['quality_levels'])->toBe(['CONTROL_CONSTRAINED'])
        ->and($row['formation_rules'])->toBe([])->and($row['control_rules'])->toHaveCount(1)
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

it('protects the supplied ISSN construction stream on helper misuse', function (): void {
    expect(class_exists(IssnFaker::class))->toBeTrue();
    expect((new ReflectionMethod(IssnFaker::class, 'build'))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-issn-stream-826471';
    try {
        $error = null;
        try {
            IssnFaker::build([$marker]);
        } catch (TypeError $caught) {
            $error = $caught;
        }
        expect($error)->toBeInstanceOf(TypeError::class)->and((string) $error)->not->toContain($marker);
        $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === IssnFaker::class));
        expect($frames)->toHaveCount(1)->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
