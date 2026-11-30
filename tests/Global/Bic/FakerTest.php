<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Global\Bic;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;

function requireBicFaker(): void
{
    expect(is_subclass_of(Bic::class, Fakeable::class))->toBeTrue()
        ->and(method_exists(Bic::class, 'fake'))->toBeTrue();
}

function bicIndependentExpected(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/expected.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['id'])->toBe('global.bic')
        ->and($fixture['countries'])->toBe(['DE', 'RO'])->and($fixture['rows'])->toHaveCount(2008);

    return $fixture;
}

it('matches independently constructed BIC strings for every seed zero through 1999 and qualified country', function (string $country, int $column): void {
    requireBicFaker();
    $fixture = bicIndependentExpected();
    $now = new DateTimeImmutable('2026-11-09T12:34:56+03:00');
    $suffixCharacters = [];
    foreach (array_slice($fixture['rows'], 0, 2000) as $seed => $row) {
        expect($row[0])->toBe($seed);
        $number = Bic::fake(country: $country, seed: $seed, now: $now);
        $raw = $number->compact();
        expect($number::class)->toBe(Bic::class)->and($raw)->toBe($row[$column])
            ->and(preg_match('/\A[A-Z]{4}'.$country.'[A-Z0-9]{2}\z/D', $raw))->toBe(1)
            ->and(Bic::parse($raw)->compact())->toBe($raw)->and(Bic::check($raw))->toBeNull()
            ->and(Bic::fake(country: $country, seed: $seed, now: $now)->compact())->toBe($raw);
        foreach (str_split(substr($raw, 6)) as $character) {
            $suffixCharacters[$character] = true;
        }
    }
    ksort($suffixCharacters);
    expect(implode('', array_keys($suffixCharacters)))->toBe('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ');
})->with([['DE', 1], ['RO', 2]]);

it('pins BIC defaults positional signed extreme and normalized seed behavior', function (): void {
    requireBicFaker();
    $fixture = bicIndependentExpected();
    $rows = array_merge(array_slice($fixture['rows'], 0, 2), [$fixture['rows'][42]], array_slice($fixture['rows'], 2000));
    foreach ($rows as $row) {
        foreach (['DE' => 1, 'RO' => 2] as $country => $column) {
            $now = new DateTimeImmutable('1800-01-01');
            expect(Bic::fake(country: $country, seed: $row[0], now: $now)->compact())->toBe($row[$column])
                ->and(Bic::fake($country, $row[0], $now)->compact())->toBe($row[$column])
                ->and(Bic::fake(country: $country, seed: $row[0] & 0xFFFFFFFF)->compact())->toBe($row[$column]);
        }
        expect(Bic::fake(seed: $row[0])->compact())->toBe($row[1]);
    }
    expect(Bic::fake(seed: 42)->compact())->toBe($fixture['rows'][42][1]);
});

it('ignores BIC clocks including extreme and deliberately uninspectable objects', function (): void {
    requireBicFaker();
    $expected = bicIndependentExpected()['rows'][42][1];
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX)] as $now) {
        expect(Bic::fake(seed: 42, now: $now)->compact())->toBe($expected);
    }
    $clock = new class ('2026-11-09') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('BIC generation must not format its supplied clock.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('BIC generation must not read its supplied timestamp.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('BIC generation must not normalize its supplied clock.');
        }
    };
    expect(Bic::fake(seed: 42, now: $clock)->compact())->toBe($expected)
        ->and(Bic::fake(seed: 42)->compact())->toBe($expected);
});

it('preserves exact BIC global RNG effects and takes exactly one seed draw when seed is absent', function (): void {
    requireBicFaker();
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(614872);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(614872);
        Bic::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], ['DE', null, null], ['now' => new DateTimeImmutable('1800-01-01')], ['country' => 'RO']] as $arguments) {
        mt_srand(614872);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(614872);
        $raw = Bic::fake(...$arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)
            ->and($raw)->toBe(Bic::fake(country: $arguments['country'] ?? 'DE', seed: $seed)->compact());
    }
});

it('refuses unsupported or noncanonical BIC generation selectors before any draw', function (string $country): void {
    requireBicFaker();
    mt_srand(614872);
    $expected = mt_rand();
    mt_srand(614872);
    try {
        Bic::fake(country: $country);
        test()->fail('Only the declared DE and RO BIC lexical generation selectors are supported.');
    } catch (InvalidArgumentException $error) {
        expect(mt_rand())->toBe($expected);
        if (strlen($country) > 4) {
            expect($error->getMessage())->not->toContain($country);
        }
    }
})->with(['', 'de', 'ro', ' DE', 'DE ', 'BE', 'US', 'XK', 'ZZ', 'private-country-71480529']);

it('protects every BIC Faker typed failure argument and declares its exact optional native shape', function (): void {
    requireBicFaker();
    $method = new ReflectionMethod(Bic::class, 'fake');
    expect($method->isPublic())->toBeTrue()->and($method->isStatic())->toBeTrue()
        ->and((string) $method->getReturnType())->toBe('static');
    $parameters = $method->getParameters();
    expect(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['country', 'seed', 'now']);
    foreach ($parameters as $index => $parameter) {
        expect((string) $parameter->getType())->toBe(['string', '?int', '?DateTimeImmutable'][$index])
            ->and($parameter->isOptional())->toBeTrue()
            ->and($parameter->getDefaultValue())->toBe(['DE', null, null][$index])
            ->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-bic-selector-71480529';
    try {
        foreach ([['country' => [$marker]], ['seed' => [$marker]], ['now' => [$marker]]] as $arguments) {
            mt_srand(614872);
            $expected = mt_rand();
            mt_srand(614872);
            try {
                Bic::fake(...$arguments);
                test()->fail('Wrong BIC Faker argument types must be refused.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and($error->getMessage())->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Bic::class && ($frame['function'] ?? '') === 'fake'));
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

it('keeps generated BIC objects explicitly maskable and lexical-only in machine-readable quality', function (): void {
    requireBicFaker();
    $number = Bic::fake(seed: 42);
    expect((new IdentifierCodec('global.bic'))->parse($number)::class)->toBe(Bic::class)
        ->and((new IdentifierPresenter())->present($number, 'masked'))->toContain('*')->not->toBe($number->compact())
        ->and((new IdentifierPresenter())->present($number, 'canonical'))->toBe($number->compact())
        ->and(Bic::corroboration())->toBe([]);
    $manifest = json_decode(file_get_contents(dirname(__DIR__, 3).'/resources/registry/faker-quality.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $rows = array_values(array_filter($manifest['rows'], static fn (array $row): bool => $row['id'] === 'global.bic'));
    expect($rows)->toHaveCount(1);
    $row = $rows[0];
    expect($row['class'])->toBe(Bic::class)->and($row['fakeable'])->toBeTrue()
        ->and($row['quality_levels'])->toBe(['LEXICAL_ONLY'])
        ->and($row['formation_rules'])->toBe([])->and($row['control_rules'])->toBe([])
        ->and($row['missing_generation_reason'])->toBeNull()
        ->and($row['rng']['algorithm'])->toBe('mulberry32')->and($row['rng']['seed_normalization'])->toBe('uint32')
        ->and($row['rng']['explicit_seed_global_draws'])->toBe(0)->and($row['rng']['null_seed_global_draws'])->toBe(1)
        ->and($row['assignment'])->toBe([
            'issued' => false, 'unissued' => false, 'reserved' => false, 'unique' => false,
            'fictional' => false, 'holder_association' => false, 'current_status' => false,
        ]);
});
