<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Global\Lei;
use Stdnum\Integration\IdentifierPresenter;

function requireLeiFaker(): void
{
    expect(is_subclass_of(Lei::class, Fakeable::class))->toBeTrue()
        ->and(method_exists(Lei::class, 'fake'))->toBeTrue();
}

function leiFakerExpected(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['id'])->toBe('global.lei')
        ->and($fixture['prefix'])->toBe('506700')->and($fixture['alphabet'])->toBe('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ')
        ->and($fixture['local_draws'])->toBe(12)->and($fixture['rows'])->toHaveCount(2008);

    return $fixture;
}

function leiIndependentRemainder(string $value): int
{
    $letters = array_combine(range('A', 'Z'), array_map(strval(...), range(10, 35)));
    $decimal = strtr($value, $letters);
    $remainder = 0;
    foreach (str_split($decimal, 6) as $piece) {
        $remainder = (int) ($remainder.str_pad($piece, strlen($piece), '0', STR_PAD_LEFT)) % 97;
    }

    return $remainder;
}

it('matches independently frozen exact LEI outputs for all seeds zero through 1999', function (): void {
    requireLeiFaker();
    $fixture = leiFakerExpected();
    $characters = [];
    $start = microtime(true);
    foreach (array_slice($fixture['rows'], 0, 2000) as $seed => [$storedSeed, $expected]) {
        expect($storedSeed)->toBe($seed);
        $number = Lei::fake(seed: $seed, now: new DateTimeImmutable('2026-11-09'));
        $raw = $number->compact();
        expect($number::class)->toBe(Lei::class)->and($raw)->toBe($expected)
            ->and(preg_match('/\A506700[A-Z0-9]{12}[0-9]{2}\z/D', $raw))->toBe(1)
            ->and(leiIndependentRemainder($raw))->toBe(1)
            ->and((int) substr($raw, -2))->toBeGreaterThanOrEqual(2)->toBeLessThanOrEqual(98)
            ->and(Lei::fake(seed: $seed)->compact())->toBe($expected)
            ->and(Lei::parse($raw)->compact())->toBe($raw)->and(Lei::check($raw))->toBeNull();
        foreach (str_split(substr($raw, 6, 12)) as $character) {
            $characters[$character] = true;
        }
    }
    ksort($characters);
    expect(implode('', array_keys($characters)))->toBe('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ')
        ->and(microtime(true) - $start)->toBeLessThan(30.0);
});

it('keeps exact signed extreme normalized named and positional LEI seeds', function (): void {
    requireLeiFaker();
    $fixture = leiFakerExpected();
    $rows = array_merge(array_slice($fixture['rows'], 0, 2), [$fixture['rows'][42]], array_slice($fixture['rows'], 2000));
    foreach ($rows as [$seed, $expected]) {
        $now = new DateTimeImmutable('1800-01-01');
        expect(Lei::fake(seed: $seed)->compact())->toBe($expected)
            ->and(Lei::fake($seed)->compact())->toBe($expected)
            ->and(Lei::fake($seed, $now)->compact())->toBe($expected)
            ->and(Lei::fake(now: $now, seed: $seed)->compact())->toBe($expected)
            ->and(Lei::fake(seed: $seed & 0xFFFFFFFF)->compact())->toBe($expected);
    }
});

it('ignores omitted null supplied extreme and uninspectable LEI clocks', function (): void {
    requireLeiFaker();
    $expected = leiFakerExpected()['rows'][42][1];
    $clock = new class ('2026-11-09') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('LEI generation must not format its supplied clock.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('LEI generation must not inspect its supplied timestamp.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('LEI generation must not normalize its supplied clock.');
        }
    };
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
        expect(Lei::fake(seed: 42, now: $now)->compact())->toBe($expected);
    }
    expect(Lei::fake(seed: 42)->compact())->toBe($expected);
});

it('preserves global MT for explicit LEI seeds and consumes exactly one seed draw otherwise', function (): void {
    requireLeiFaker();
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(614872);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(614872);
        Lei::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
        mt_srand(614872);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(614872);
        $raw = Lei::fake(...$arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)
            ->and($raw)->toBe(Lei::fake(seed: $seed)->compact());
    }
});

it('protects every LEI Faker typed argument and preserves its optional public signature', function (): void {
    requireLeiFaker();
    $method = new ReflectionMethod(Lei::class, 'fake');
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
    $marker = 'private-lei-faker-29471608';
    try {
        foreach ([['seed' => [$marker]], ['now' => [$marker]]] as $arguments) {
            mt_srand(614872);
            $expected = mt_rand();
            mt_srand(614872);
            try {
                Lei::fake(...$arguments);
                test()->fail('LEI Faker refuses wrongly typed arguments.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Lei::class && ($frame['function'] ?? '') === 'fake'));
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

it('labels LEI construction source and control constrained with no assignment or current-status promise', function (): void {
    requireLeiFaker();
    $manifest = json_decode(file_get_contents(dirname(__DIR__, 3).'/resources/registry/faker-quality.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $rows = array_values(array_filter($manifest['rows'], static fn (array $row): bool => $row['id'] === 'global.lei'));
    expect($rows)->toHaveCount(1);
    $row = $rows[0];
    expect($row['class'])->toBe(Lei::class)->and($row['fakeable'])->toBeTrue()
        ->and($row['quality_levels'])->toBe(['SOURCE_CONSTRAINED', 'CONTROL_CONSTRAINED'])
        ->and($row['formation_rules'])->not->toBeEmpty()->and($row['control_rules'])->not->toBeEmpty()
        ->and($row['missing_generation_reason'])->toBeNull()
        ->and($row['rng']['algorithm'])->toBe('mulberry32')->and($row['rng']['seed_normalization'])->toBe('uint32')
        ->and($row['rng']['explicit_seed_global_draws'])->toBe(0)->and($row['rng']['null_seed_global_draws'])->toBe(1)
        ->and($row['assignment'])->toBe([
            'issued' => false, 'unissued' => false, 'reserved' => false, 'unique' => false,
            'fictional' => false, 'holder_association' => false, 'current_status' => false,
        ]);
    $number = Lei::fake(seed: 42);
    $presenter = new IdentifierPresenter();
    expect($presenter->present($number, 'masked'))->toContain('*')->not->toBe($number->compact())
        ->and($presenter->present($number, 'canonical'))->toBe($number->compact());
});
