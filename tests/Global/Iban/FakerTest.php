<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Global\Iban;

function ibanGenerated(array $arguments = []): Iban
{
    expect(class_exists(Iban::class))->toBeTrue()
        ->and(is_subclass_of(Iban::class, Fakeable::class))->toBeTrue()
        ->and(method_exists(Iban::class, 'fake'))->toBeTrue();

    return Iban::fake(...$arguments);
}

function ibanSeedFixture(): array
{
    $data = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)->and(array_keys($data['subsets']))->toBe(['DE', 'RO'])
        ->and($data['rows'])->toHaveCount(2008);

    return $data;
}

it('matches independently constructed DE and RO outputs for seeds zero through 1999', function (string $country, int $column, string $pattern): void {
    $data = ibanSeedFixture();
    $now = new DateTimeImmutable('2026-11-09T12:34:56+03:00');
    foreach (array_slice($data['rows'], 0, 2000) as $seed => $row) {
        expect($row[0])->toBe($seed);
        $value = ibanGenerated(['country' => $country, 'seed' => $seed, 'now' => $now]);
        expect($value->compact())->toBe($row[$column])
            ->and(preg_match($pattern, $value->compact()))->toBe(1)
            ->and((int) substr($value->compact(), 2, 2))->toBeGreaterThanOrEqual(2)->toBeLessThanOrEqual(98)
            ->and(Iban::check($value->compact()))->toBeNull()
            ->and(Iban::parse($value->compact())->compact())->toBe($row[$column])
            ->and(ibanGenerated(['country' => $country, 'seed' => $seed, 'now' => $now])->compact())->toBe($row[$column]);
    }
})->with([
    'Germany numeric BBAN' => ['DE', 1, '/\ADE[0-9]{20}\z/D'],
    'Romania letter bank component mixed account' => ['RO', 2, '/\ARO[0-9]{2}[A-Z]{4}[0-9A-Z]{16}\z/D'],
]);

it('pins the DE default and exact uint32 signed extreme normalized and positional seed results', function (): void {
    $data = ibanSeedFixture();
    expect(ibanGenerated(['seed' => 42])->compact())->toBe($data['rows'][42][1]);
    $rows = array_merge(array_slice($data['rows'], 0, 2), [$data['rows'][42]], array_slice($data['rows'], 2000));
    foreach (['DE' => 1, 'RO' => 2] as $country => $column) {
        foreach ($rows as $row) {
            [$seed] = $row;
            expect(ibanGenerated(['country' => $country, 'seed' => $seed])->compact())->toBe($row[$column])
                ->and(ibanGenerated([$country, $seed, null])->compact())->toBe($row[$column])
                ->and(ibanGenerated(['country' => $country, 'seed' => $seed & 0xFFFFFFFF])->compact())->toBe($row[$column]);
        }
    }
});

it('ignores supplied omitted null and hostile clocks without clock inspection', function (): void {
    $data = ibanSeedFixture();
    $clock = new class ('2026-11-09') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('IBAN structural construction must not format a clock.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('IBAN structural construction must not read a timestamp.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('IBAN structural construction must not normalize a clock.');
        }
    };
    foreach (['DE' => 1, 'RO' => 2] as $country => $column) {
        foreach ([null, $clock, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX)] as $now) {
            expect(ibanGenerated(['country' => $country, 'seed' => 42, 'now' => $now])->compact())->toBe($data['rows'][42][$column]);
        }
        expect(ibanGenerated(['country' => $country, 'seed' => 42])->compact())->toBe($data['rows'][42][$column]);
    }
});

it('preserves exact global MT effects for explicit versus null seeds in each qualified country', function (): void {
    foreach (['DE', 'RO'] as $country) {
        foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
            mt_srand(618490);
            $expected = [mt_rand(), mt_rand(), mt_rand()];
            mt_srand(618490);
            ibanGenerated(['country' => $country, 'seed' => $seed]);
            expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
        }
        foreach ([['country' => $country], ['country' => $country, 'seed' => null], [$country, null, null], ['country' => $country, 'now' => new DateTimeImmutable('1900-01-01')]] as $arguments) {
            mt_srand(618490);
            $chosenSeed = mt_rand(0, 0x7FFFFFFF);
            $expected = [mt_rand(), mt_rand(), mt_rand()];
            mt_srand(618490);
            $actual = ibanGenerated($arguments)->compact();
            expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)
                ->and($actual)->toBe(ibanGenerated(['country' => $country, 'seed' => $chosenSeed])->compact());
        }
    }
    mt_srand(618490);
    $chosenSeed = mt_rand(0, 0x7FFFFFFF);
    $expectedNext = mt_rand();
    mt_srand(618490);
    expect(ibanGenerated()->compact())->toBe(ibanGenerated(['seed' => $chosenSeed])->compact())
        ->and(mt_rand())->toBe($expectedNext);
});

it('refuses unqualified countries before drawing without pretending every parsed profile has a Faker', function (): void {
    ibanGenerated(['seed' => 42]);
    foreach (['FR', 'XK', 'GB', 'US', 'ZZ', '', 'de', 'ro', "DE\n", 'DE-untrusted-selector'] as $country) {
        mt_srand(618490);
        $expected = mt_rand();
        mt_srand(618490);
        try {
            Iban::fake(country: $country);
            test()->fail('Only the documented strict DE/RO selectors qualify for generation.');
        } catch (InvalidArgumentException $error) {
            expect(mt_rand())->toBe($expected);
            if (strlen($country) > 2) {
                expect($error->getMessage())->not->toContain($country);
            }
        }
    }
});

it('exposes only sensitive country seed clock arguments and no account or bank-assignment options', function (): void {
    ibanGenerated(['seed' => 42]);
    $method = new ReflectionMethod(Iban::class, 'fake');
    expect((string) $method->getReturnType())->toBe('static');
    $parameters = $method->getParameters();
    expect(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['country', 'seed', 'now']);
    foreach ($parameters as $parameter) {
        expect($parameter->isOptional())->toBeTrue()->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    expect((string) $parameters[0]->getType())->toBe('string')->and($parameters[0]->getDefaultValue())->toBe('DE');
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $needle = 'private-iban-faker-option-19580621';
    try {
        foreach ([['country' => [$needle]], ['seed' => [$needle]], ['now' => [$needle]], ['seed' => $needle], ['now' => $needle]] as $arguments) {
            mt_srand(618490);
            $expected = mt_rand();
            mt_srand(618490);
            try {
                Iban::fake(...$arguments);
                test()->fail('Wrong IBAN generation argument types must throw.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and($error->getMessage())->not->toContain($needle);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Iban::class && ($frame['function'] ?? '') === 'fake'));
                expect($frames)->toHaveCount(1);
                foreach ($frames[0]['args'] as $argument) {
                    expect($argument)->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        foreach (['bank', 'account', 'reserved', 'status', 'bic', 'owner'] as $option) {
            try {
                Iban::fake(...[$option => $needle]);
                test()->fail('IBAN generation exposes no implied bank/account-assignment option.');
            } catch (Error $error) {
                expect($error->getMessage())->toBe('Unknown named parameter $'.$option);
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});

it('declares local international-control quality with every assignment promise false', function (): void {
    ibanGenerated(['seed' => 42]);
    $manifest = json_decode(file_get_contents(dirname(__DIR__, 3).'/resources/registry/faker-quality.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $rows = array_values(array_filter($manifest['rows'], static fn (array $row): bool => $row['id'] === 'global.iban'));
    expect($rows)->toHaveCount(1);
    $row = $rows[0];
    expect($row['class'])->toBe(Iban::class)->and($row['fakeable'])->toBeTrue()
        ->and($row['quality_levels'])->toBe(['SOURCE_CONSTRAINED', 'CONTROL_CONSTRAINED'])
        ->and($row['formation_rules'])->not->toBe([])->and($row['control_rules'])->not->toBe([])
        ->and($row['control_applicability'])->toBe('ALL')->and($row['missing_generation_reason'])->toBeNull()
        ->and($row['clock']['policy'])->toBe('IGNORED')
        ->and($row['rng']['algorithm'])->toBe('mulberry32')->and($row['rng']['seed_normalization'])->toBe('uint32')
        ->and($row['rng']['explicit_seed_global_draws'])->toBe(0)->and($row['rng']['null_seed_global_draws'])->toBe(1)
        ->and($row['assignment'])->toBe([
            'issued' => false, 'unissued' => false, 'reserved' => false, 'unique' => false,
            'fictional' => false, 'holder_association' => false, 'current_status' => false,
        ]);
});
