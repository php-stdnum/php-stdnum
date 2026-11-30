<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Global\Doi;
use Stdnum\Global\Internal\DoiFaker;
use Stdnum\Support\Random;

function doiFakerFixture(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['algorithm'])->toBe('mulberry32')
        ->and($fixture['local_draws'])->toBe(16)
        ->and($fixture['prefix'])->toBe('10.1000/stdnum.')->and($fixture['rows'])->toHaveCount(2008);

    return $fixture['rows'];
}

function requireDoiFaker(): void
{
    expect(is_subclass_of(Doi::class, Fakeable::class))->toBeTrue()->and(method_exists(Doi::class, 'fake'))->toBeTrue();
}

it('matches independent DOI seeds zero through 1999 within the sixteen-draw structural subset', function (): void {
    requireDoiFaker();
    $initials = [];
    foreach (array_slice(doiFakerFixture(), 0, 2000) as $seed => $row) {
        expect($row['seed'])->toBe($seed);
        $number = Doi::fake(seed: $seed, now: new DateTimeImmutable('2026-11-10'));
        $raw = $number->compact();
        expect($number::class)->toBe(Doi::class)->and($raw)->toBe($row['doi'])
            ->and($raw)->toMatch('/\A10\.1000\/stdnum\.[0-9a-f]{16}\z/D')
            ->and(Doi::fake(seed: $seed)->compact())->toBe($raw)
            ->and(Doi::parse($raw)->compact())->toBe($raw)->and(Doi::check($raw))->toBeNull()
            ->and($number->format(Stdnum\Global\DoiFormat::Uri))->toBe('https://doi.org/'.$raw);
        $initials[$raw[15]] = true;
    }
    ksort($initials);
    expect(implode('', array_keys($initials)))->toBe('0123456789abcdef');
});

it('preserves DOI signed extreme uint32-equivalent positional and named seed mapping', function (): void {
    requireDoiFaker();
    $rows = doiFakerFixture();
    foreach (array_merge(array_slice($rows, 0, 2), [$rows[42]], array_slice($rows, 1999)) as $row) {
        $seed = $row['seed'];
        $now = new DateTimeImmutable('1800-01-01');
        expect(Doi::fake($seed)->compact())->toBe($row['doi'])
            ->and(Doi::fake($seed, $now)->compact())->toBe($row['doi'])
            ->and(Doi::fake(now: $now, seed: $seed)->compact())->toBe($row['doi'])
            ->and(Doi::fake(seed: $seed & 0xFFFFFFFF)->compact())->toBe($row['doi']);
    }
});

it('uses precisely sixteen DOI hexadecimal draws and no retry', function (): void {
    requireDoiFaker();
    expect(class_exists(DoiFaker::class))->toBeTrue();
    foreach ([0, 42, 1999, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $rows = array_values(array_filter(doiFakerFixture(), static fn (array $row): bool => $row['seed'] === $seed));
        expect($rows)->toHaveCount(1)->and($rows[0]['draws_u32'])->toHaveCount(16);
        $expected = new Random($seed);
        foreach ($rows[0]['draws_u32'] as $word) {
            expect($expected->nextFloat())->toBe($word / 4294967296);
        }
        $random = new Random($seed);
        expect(DoiFaker::build($random))->toBe($rows[0]['doi'])
            ->and($random->nextFloat())->toBe($expected->nextFloat());
    }
});

it('ignores DOI omitted null supplied extreme and hostile clocks without inspection', function (): void {
    requireDoiFaker();
    $expected = doiFakerFixture()[42]['doi'];
    $clock = new class ('2026-11-10') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('DOI generation must not inspect a clock.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('DOI generation must not inspect a timestamp.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('DOI generation must not normalize a clock.');
        }
    };
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
        expect(Doi::fake(seed: 42, now: $now)->compact())->toBe($expected);
    }
    expect(Doi::fake(seed: 42)->compact())->toBe($expected);
});

it('preserves explicit DOI global MT and takes exactly one global seed draw when null', function (): void {
    requireDoiFaker();
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(491738);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(491738);
        Doi::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
        mt_srand(491738);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(491738);
        $raw = Doi::fake(...$arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)
            ->and($raw)->toBe(Doi::fake(seed: $seed)->compact());
    }
});

it('protects exact DOI Faker signatures and actual wrongly typed argument traces', function (): void {
    requireDoiFaker();
    $method = new ReflectionMethod(Doi::class, 'fake');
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
    $marker = 'private-doi-faker-26715094';
    try {
        foreach ([['seed' => [$marker]], ['now' => [$marker]]] as $arguments) {
            mt_srand(491738);
            $expected = mt_rand();
            mt_srand(491738);
            try {
                Doi::fake(...$arguments);
                test()->fail('DOI Faker must reject wrongly typed arguments.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Doi::class && ($frame['function'] ?? '') === 'fake'));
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

it('records lexical construction without checksum or allocation promises', function (): void {
    requireDoiFaker();
    $manifest = json_decode(file_get_contents(dirname(__DIR__, 3).'/resources/registry/faker-quality.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $rows = array_values(array_filter($manifest['rows'], static fn (array $row): bool => $row['id'] === 'global.doi'));
    expect($rows)->toHaveCount(1);
    $row = $rows[0];
    expect($row['class'])->toBe(Doi::class)->and($row['fakeable'])->toBeTrue()
        ->and($row['quality_levels'])->toBe(['LEXICAL_ONLY'])
        ->and($row['formation_rules'])->toHaveCount(1)->and($row['control_rules'])->toHaveCount(0)
        ->and($row['formation_rules'][0]['evidence_grade'])->toBe('UNSOURCED')
        ->and($row['control_applicability'])->toBe('NONE')->and($row['missing_generation_reason'])->toBeNull()
        ->and($row['rng']['algorithm'])->toBe('mulberry32')->and($row['rng']['seed_normalization'])->toBe('uint32')
        ->and($row['rng']['explicit_seed_global_draws'])->toBe(0)->and($row['rng']['null_seed_global_draws'])->toBe(1)
        ->and($row['clock']['policy'])->toBe('IGNORED')
        ->and($row['assignment'])->toBe([
            'issued' => false, 'unissued' => false, 'reserved' => false, 'unique' => false,
            'fictional' => false, 'holder_association' => false, 'current_status' => false,
        ]);
});

it('protects the supplied DOI construction stream on actual helper misuse', function (): void {
    expect(class_exists(DoiFaker::class))->toBeTrue();
    expect((new ReflectionMethod(DoiFaker::class, 'build'))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-doi-stream-169472';
    try {
        $error = null;
        try {
            DoiFaker::build([$marker]);
        } catch (TypeError $caught) {
            $error = $caught;
        }
        expect($error)->toBeInstanceOf(TypeError::class)->and((string) $error)->not->toContain($marker);
        $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === DoiFaker::class));
        expect($frames)->toHaveCount(1)->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
