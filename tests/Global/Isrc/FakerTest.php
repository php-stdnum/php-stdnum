<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Global\Internal\IsrcFaker;
use Stdnum\Global\Isrc;
use Stdnum\Support\Random;

function isrcFakerFixture(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['algorithm'])->toBe('mulberry32')
        ->and($fixture['local_draws'])->toBe(1)->and($fixture['prefix'])->toBe('USAAA')
        ->and($fixture['reference_year'])->toBe('20')->and($fixture['designation_range'])->toBe([0, 99999])
        ->and($fixture['rows'])->toHaveCount(2010);

    return $fixture['rows'];
}

function requireIsrcFaker(): void
{
    expect(is_subclass_of(Isrc::class, Fakeable::class))->toBeTrue()->and(method_exists(Isrc::class, 'fake'))->toBeTrue();
}

it('matches independent ISRC seeds zero through 1999 within the single-draw structural subset', function (): void {
    requireIsrcFaker();
    $initials = [];
    foreach (array_slice(isrcFakerFixture(), 0, 2000) as $seed => $row) {
        expect($row['seed'])->toBe($seed);
        $number = Isrc::fake(seed: $seed, now: new DateTimeImmutable('2026-11-10'));
        $raw = $number->compact();
        expect($number::class)->toBe(Isrc::class)->and($raw)->toBe($row['isrc'])
            ->and($raw)->toMatch('/\AUSAAA20[0-9]{5}\z/D')
            ->and(Isrc::fake(seed: $seed)->compact())->toBe($raw)
            ->and(Isrc::parse($raw)->compact())->toBe($raw)->and(Isrc::check($raw))->toBeNull();
        $initials[$raw[7]] = true;
    }
    ksort($initials);
    expect(implode('', array_keys($initials)))->toBe('0123456789');
});

it('preserves ISRC signed extreme uint32-equivalent positional and named seed mapping', function (): void {
    requireIsrcFaker();
    $rows = isrcFakerFixture();
    foreach (array_merge(array_slice($rows, 0, 2), [$rows[42]], array_slice($rows, 1999)) as $row) {
        $seed = $row['seed'];
        $now = new DateTimeImmutable('1800-01-01');
        expect(Isrc::fake($seed)->compact())->toBe($row['isrc'])
            ->and(Isrc::fake($seed, $now)->compact())->toBe($row['isrc'])
            ->and(Isrc::fake(now: $now, seed: $seed)->compact())->toBe($row['isrc'])
            ->and(Isrc::fake(seed: $seed & 0xFFFFFFFF)->compact())->toBe($row['isrc']);
    }
});

it('uses precisely one ISRC local draw without checksum append nested streams or retry', function (): void {
    requireIsrcFaker();
    expect(class_exists(IsrcFaker::class))->toBeTrue();
    foreach ([0, 42, 1999, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $rows = array_values(array_filter(isrcFakerFixture(), static fn (array $row): bool => $row['seed'] === $seed));
        expect($rows)->toHaveCount(1)->and($rows[0]['draws_u32'])->toHaveCount(1);
        $expected = new Random($seed);
        expect($expected->nextFloat())->toBe($rows[0]['draws_u32'][0] / 4294967296);
        $random = new Random($seed);
        expect(IsrcFaker::build($random))->toBe($rows[0]['isrc'])
            ->and($random->nextFloat())->toBe($expected->nextFloat());
    }
});

it('ignores ISRC omitted null supplied extreme and hostile clocks without inspection', function (): void {
    requireIsrcFaker();
    $expected = isrcFakerFixture()[42]['isrc'];
    $clock = new class ('2026-11-10') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('ISRC generation must not inspect a clock.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('ISRC generation must not inspect a timestamp.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('ISRC generation must not normalize a clock.');
        }
    };
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
        expect(Isrc::fake(seed: 42, now: $now)->compact())->toBe($expected);
    }
    expect(Isrc::fake(seed: 42)->compact())->toBe($expected);
});

it('preserves explicit ISRC global MT and takes exactly one global seed draw when null', function (): void {
    requireIsrcFaker();
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(491738);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(491738);
        Isrc::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
        mt_srand(491738);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(491738);
        $raw = Isrc::fake(...$arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)
            ->and($raw)->toBe(Isrc::fake(seed: $seed)->compact());
    }
});

it('protects exact ISRC Faker signatures and actual wrongly typed argument traces', function (): void {
    requireIsrcFaker();
    $method = new ReflectionMethod(Isrc::class, 'fake');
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
    $marker = 'private-isrc-faker-26715094';
    try {
        foreach ([['seed' => [$marker]], ['now' => [$marker]]] as $arguments) {
            mt_srand(491738);
            $expected = mt_rand();
            mt_srand(491738);
            try {
                Isrc::fake(...$arguments);
                test()->fail('ISRC Faker must reject wrongly typed arguments.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Isrc::class && ($frame['function'] ?? '') === 'fake'));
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

it('records ISRC source constraints with no control constrained quality or assignment promise', function (): void {
    requireIsrcFaker();
    $manifest = json_decode(file_get_contents(dirname(__DIR__, 3).'/resources/registry/faker-quality.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $rows = array_values(array_filter($manifest['rows'], static fn (array $row): bool => $row['id'] === 'global.isrc'));
    expect($rows)->toHaveCount(1);
    $row = $rows[0];
    expect($row['class'])->toBe(Isrc::class)->and($row['fakeable'])->toBeTrue()
        ->and($row['quality_levels'])->toBe(['SOURCE_CONSTRAINED'])
        ->and($row['formation_rules'])->toHaveCount(1)->and($row['control_rules'])->toBe([])
        ->and($row['control_applicability'])->toBe('NONE')->and($row['missing_generation_reason'])->toBeNull()
        ->and($row['formation_rules'][0]['evidence_grade'])->toBe('SOURCED')
        ->and($row['rng']['algorithm'])->toBe('mulberry32')->and($row['rng']['seed_normalization'])->toBe('uint32')
        ->and($row['rng']['explicit_seed_global_draws'])->toBe(0)->and($row['rng']['null_seed_global_draws'])->toBe(1)
        ->and($row['rng']['local_draws'])->toBe('1')->and($row['clock']['policy'])->toBe('IGNORED')
        ->and($row['assignment'])->toBe([
            'issued' => false, 'unissued' => false, 'reserved' => false, 'unique' => false,
            'fictional' => false, 'holder_association' => false, 'current_status' => false,
        ]);
});

it('protects the supplied ISRC construction stream on actual helper misuse', function (): void {
    expect(class_exists(IsrcFaker::class))->toBeTrue();
    expect((new ReflectionMethod(IsrcFaker::class, 'build'))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-isrc-stream-169472';
    try {
        $error = null;
        try {
            IsrcFaker::build([$marker]);
        } catch (TypeError $caught) {
            $error = $caught;
        }
        expect($error)->toBeInstanceOf(TypeError::class)->and((string) $error)->not->toContain($marker);
        $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === IsrcFaker::class));
        expect($frames)->toHaveCount(1)->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
