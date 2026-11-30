<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Global\Internal\OrcidFaker;
use Stdnum\Global\Orcid;
use Stdnum\Support\Random;

function orcidFakerFixture(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['algorithm'])->toBe('mulberry32')
        ->and($fixture['local_draws'])->toBe(7)->and($fixture['body_width'])->toBe(15)
        ->and($fixture['prefix'])->toBe('00000002')->and($fixture['digit_range'])->toBe([0, 9])->and($fixture['rows'])->toHaveCount(2008);

    return $fixture['rows'];
}

function orcidFakerIndependentAggregate(#[SensitiveParameter] string $value): int
{
    $sum = $value[15] === 'X' ? 10 : (int) $value[15];
    foreach ([10, 5, 8, 4, 2, 1, 6, 3, 7, 9, 10, 5, 8, 4, 2] as $index => $weight) {
        $sum += (int) $value[$index] * $weight;
    }

    return $sum;
}

function requireOrcidFaker(): void
{
    expect(is_subclass_of(Orcid::class, Fakeable::class))->toBeTrue()->and(method_exists(Orcid::class, 'fake'))->toBeTrue();
}

it('matches independent ORCID seeds zero through 1999 within the seven-draw structural subset', function (): void {
    requireOrcidFaker();
    $initials = [];
    foreach (array_slice(orcidFakerFixture(), 0, 2000) as $seed => $row) {
        expect($row['seed'])->toBe($seed);
        $number = Orcid::fake(seed: $seed, now: new DateTimeImmutable('2026-11-10'));
        $raw = $number->compact();
        expect($number::class)->toBe(Orcid::class)->and($raw)->toBe($row['orcid'])
            ->and($raw)->toMatch('/\A00000002[0-9]{7}[0-9X]\z/D')
            ->and(orcidFakerIndependentAggregate($raw) % 11)->toBe(1)
            ->and(Orcid::fake(seed: $seed)->compact())->toBe($raw)
            ->and(Orcid::parse($raw)->compact())->toBe($raw)->and(Orcid::check($raw))->toBeNull()
            ->and($number->format(Stdnum\Global\OrcidFormat::Uri))->toBe('https://orcid.org/'.substr($raw, 0, 4).'-'.substr($raw, 4, 4).'-'.substr($raw, 8, 4).'-'.substr($raw, 12, 4));
        $initials[$raw[15]] = true;
    }
    ksort($initials);
    expect(implode('', array_keys($initials)))->toBe('0123456789X');
});

it('preserves ORCID signed extreme uint32-equivalent positional and named seed mapping', function (): void {
    requireOrcidFaker();
    $rows = orcidFakerFixture();
    foreach (array_merge(array_slice($rows, 0, 2), [$rows[42]], array_slice($rows, 1999)) as $row) {
        $seed = $row['seed'];
        $now = new DateTimeImmutable('1800-01-01');
        expect(Orcid::fake($seed)->compact())->toBe($row['orcid'])
            ->and(Orcid::fake($seed, $now)->compact())->toBe($row['orcid'])
            ->and(Orcid::fake(now: $now, seed: $seed)->compact())->toBe($row['orcid'])
            ->and(Orcid::fake(seed: $seed & 0xFFFFFFFF)->compact())->toBe($row['orcid']);
    }
});

it('uses precisely seven ORCID decimal draws with MOD11-2 completion and no retry', function (): void {
    requireOrcidFaker();
    expect(class_exists(OrcidFaker::class))->toBeTrue();
    foreach ([0, 42, 1999, -1, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        $rows = array_values(array_filter(orcidFakerFixture(), static fn (array $row): bool => $row['seed'] === $seed));
        expect($rows)->toHaveCount(1)->and($rows[0]['draws_u32'])->toHaveCount(7);
        $expected = new Random($seed);
        foreach ($rows[0]['draws_u32'] as $word) {
            expect($expected->nextFloat())->toBe($word / 4294967296);
        }
        $random = new Random($seed);
        expect(OrcidFaker::build($random))->toBe($rows[0]['orcid'])
            ->and($random->nextFloat())->toBe($expected->nextFloat());
    }
});

it('ignores ORCID omitted null supplied extreme and hostile clocks without inspection', function (): void {
    requireOrcidFaker();
    $expected = orcidFakerFixture()[42]['orcid'];
    $clock = new class ('2026-11-10') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('ORCID generation must not inspect a clock.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('ORCID generation must not inspect a timestamp.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('ORCID generation must not normalize a clock.');
        }
    };
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
        expect(Orcid::fake(seed: 42, now: $now)->compact())->toBe($expected);
    }
    expect(Orcid::fake(seed: 42)->compact())->toBe($expected);
});

it('preserves explicit ORCID global MT and takes exactly one global seed draw when null', function (): void {
    requireOrcidFaker();
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(491738);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(491738);
        Orcid::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
        mt_srand(491738);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(491738);
        $raw = Orcid::fake(...$arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)
            ->and($raw)->toBe(Orcid::fake(seed: $seed)->compact());
    }
});

it('protects exact ORCID Faker signatures and actual wrongly typed argument traces', function (): void {
    requireOrcidFaker();
    $method = new ReflectionMethod(Orcid::class, 'fake');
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
    $marker = 'private-orcid-faker-26715094';
    try {
        foreach ([['seed' => [$marker]], ['now' => [$marker]]] as $arguments) {
            mt_srand(491738);
            $expected = mt_rand();
            mt_srand(491738);
            try {
                Orcid::fake(...$arguments);
                test()->fail('ORCID Faker must reject wrongly typed arguments.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Orcid::class && ($frame['function'] ?? '') === 'fake'));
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

it('records sourced range context and control dimensions without allocation promises', function (): void {
    requireOrcidFaker();
    $manifest = json_decode(file_get_contents(dirname(__DIR__, 3).'/resources/registry/faker-quality.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $rows = array_values(array_filter($manifest['rows'], static fn (array $row): bool => $row['id'] === 'global.orcid'));
    expect($rows)->toHaveCount(1);
    $row = $rows[0];
    expect($row['class'])->toBe(Orcid::class)->and($row['fakeable'])->toBeTrue()
        ->and($row['quality_levels'])->toBe(['SOURCE_CONSTRAINED', 'CONTROL_CONSTRAINED'])
        ->and($row['formation_rules'])->toHaveCount(1)->and($row['control_rules'])->toHaveCount(1)
        ->and($row['formation_rules'][0]['evidence_grade'])->toBe('SOURCED')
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

it('protects the supplied ORCID construction stream on actual helper misuse', function (): void {
    expect(class_exists(OrcidFaker::class))->toBeTrue();
    expect((new ReflectionMethod(OrcidFaker::class, 'build'))->getParameters()[0]->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-orcid-stream-169472';
    try {
        $error = null;
        try {
            OrcidFaker::build([$marker]);
        } catch (TypeError $caught) {
            $error = $caught;
        }
        expect($error)->toBeInstanceOf(TypeError::class)->and((string) $error)->not->toContain($marker);
        $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === OrcidFaker::class));
        expect($frames)->toHaveCount(1)->and($frames[0]['args'][0])->toBeInstanceOf(SensitiveParameterValue::class);
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});
