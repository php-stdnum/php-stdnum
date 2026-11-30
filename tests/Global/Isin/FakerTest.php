<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Global\Isin;
use Stdnum\Integration\IdentifierPresenter;

function requireIsinFaker(): void
{
    expect(is_subclass_of(Isin::class, Fakeable::class))->toBeTrue()
        ->and(method_exists(Isin::class, 'fake'))->toBeTrue();
}

function isinFakerExpected(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['id'])->toBe('global.isin')
        ->and($fixture['country'])->toBe('DE')->and($fixture['fixed_body_prefix'])->toBe('DE000')
        ->and($fixture['numeric_min'])->toBe(0)->and($fixture['numeric_max'])->toBe(999999)
        ->and($fixture['local_draws'])->toBe(1)->and($fixture['rows'])->toHaveCount(2008)
        ->and($fixture['endpoints'])->toHaveCount(2);

    return $fixture;
}

function isinIndependentDecimalSum(string $value): int
{
    // A forward full-code calculation, distinct from right-to-left body formation.
    $mapping = array_combine(range('A', 'Z'), array_map(strval(...), range(10, 35)));
    $decimal = strtr($value, $mapping);
    $sum = 0;
    foreach (str_split($decimal) as $position => $digit) {
        $product = (int) $digit * ($position % 2 === strlen($decimal) % 2 ? 2 : 1);
        $sum += intdiv($product, 10) + $product % 10;
    }

    return $sum;
}

it('matches the independently frozen exact German ISIN output for all seeds zero through 1999', function (): void {
    requireIsinFaker();
    $fixture = isinFakerExpected();
    $digits = [];
    $controls = [];
    $start = microtime(true);
    foreach (array_slice($fixture['rows'], 0, 2000) as $seed => [$storedSeed, $expected]) {
        expect($storedSeed)->toBe($seed);
        $number = Isin::fake(seed: $seed, now: new DateTimeImmutable('2026-11-09'));
        $raw = $number->compact();
        expect($number::class)->toBe(Isin::class)->and($raw)->toBe($expected)
            ->and(preg_match('/\ADE000[0-9]{7}\z/D', $raw))->toBe(1)
            ->and(strlen(substr($raw, 2, 9)))->toBe(9)
            ->and(isinIndependentDecimalSum($raw) % 10)->toBe(0)
            ->and(Isin::fake(country: 'DE', seed: $seed)->compact())->toBe($expected)
            ->and(Isin::fake(seed: $seed)->compact())->toBe($expected)
            ->and(Isin::parse($raw)->compact())->toBe($raw)->and(Isin::check($raw))->toBeNull();
        foreach (str_split(substr($raw, 5, 6)) as $digit) {
            $digits[$digit] = true;
        }
        $controls[substr($raw, -1)] = true;
    }
    ksort($digits);
    ksort($controls);
    expect(implode('', array_keys($digits)))->toBe('0123456789')
        ->and(implode('', array_keys($controls)))->toBe('0123456789')
        ->and(microtime(true) - $start)->toBeLessThan(30.0);
});

it('keeps exact signed extreme normalized named positional and domain endpoint ISIN seeds', function (): void {
    requireIsinFaker();
    $fixture = isinFakerExpected();
    $rows = array_merge(array_slice($fixture['rows'], 0, 2), [$fixture['rows'][42]], array_slice($fixture['rows'], 2000), $fixture['endpoints']);
    foreach ($rows as [$seed, $expected]) {
        $now = new DateTimeImmutable('1800-01-01');
        expect(Isin::fake(seed: $seed)->compact())->toBe($expected)
            ->and(Isin::fake('DE', $seed)->compact())->toBe($expected)
            ->and(Isin::fake('DE', $seed, $now)->compact())->toBe($expected)
            ->and(Isin::fake(now: $now, seed: $seed, country: 'DE')->compact())->toBe($expected)
            ->and(Isin::fake(seed: $seed & 0xFFFFFFFF)->compact())->toBe($expected);
    }
    expect($fixture['rows'][42])->toBe([42, 'DE0006011034'])
        ->and($fixture['endpoints'])->toBe([[879806, 'DE0000000009'], [1600082, 'DE0009999995']]);
});

it('refuses every unqualified ISIN generation selector before touching global randomness', function (): void {
    requireIsinFaker();
    foreach (['', 'de', 'DE ', 'RO', 'US', 'FR', 'GB', 'EU', 'XS', 'XA', 'XB', 'XC', 'XD', 'EZ', 'XT', 'XK', 'ZZ', "D\u{0415}", 'private-isin-selector-923781'] as $country) {
        foreach ([null, 42, -42] as $seed) {
            mt_srand(418623);
            $expected = [mt_rand(), mt_rand()];
            mt_srand(418623);
            try {
                Isin::fake(country: $country, seed: $seed);
                test()->fail('An unqualified ISIN constructive profile must be refused.');
            } catch (InvalidArgumentException $error) {
                expect([mt_rand(), mt_rand()])->toBe($expected)
                    ->and($error->getPrevious())->toBeNull();
                if (strlen($country) > 3) {
                    expect($error->getMessage())->not->toContain($country);
                }
            }
        }
    }
});

it('ignores omitted null supplied extreme and uninspectable ISIN clocks', function (): void {
    requireIsinFaker();
    $expected = isinFakerExpected()['rows'][42][1];
    $clock = new class ('2026-11-09') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('ISIN generation must not format its supplied clock.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('ISIN generation must not inspect its supplied timestamp.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('ISIN generation must not normalize its supplied clock.');
        }
    };
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX), $clock] as $now) {
        expect(Isin::fake(seed: 42, now: $now)->compact())->toBe($expected);
    }
    expect(Isin::fake(seed: 42)->compact())->toBe($expected);
});

it('preserves global MT for explicit ISIN seeds and consumes exactly one seed draw otherwise', function (): void {
    requireIsinFaker();
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(418623);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(418623);
        Isin::fake(seed: $seed);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], ['DE', null, null], ['now' => new DateTimeImmutable('1800-01-01')]] as $arguments) {
        mt_srand(418623);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(418623);
        $raw = Isin::fake(...$arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)
            ->and($raw)->toBe(Isin::fake(seed: $seed)->compact());
    }
});

it('protects every ISIN Faker typed argument and preserves its optional public signature', function (): void {
    requireIsinFaker();
    $method = new ReflectionMethod(Isin::class, 'fake');
    expect($method->isPublic())->toBeTrue()->and($method->isStatic())->toBeTrue()
        ->and((string) $method->getReturnType())->toBe('static');
    $parameters = $method->getParameters();
    expect(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['country', 'seed', 'now']);
    foreach ($parameters as $index => $parameter) {
        expect((string) $parameter->getType())->toBe(['string', '?int', '?DateTimeImmutable'][$index])
            ->and($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBe(['DE', null, null][$index])
            ->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $marker = 'private-isin-faker-26847091';
    try {
        foreach ([['country' => [$marker]], ['seed' => [$marker]], ['now' => [$marker]]] as $arguments) {
            mt_srand(418623);
            $expected = mt_rand();
            mt_srand(418623);
            try {
                Isin::fake(...$arguments);
                test()->fail('ISIN Faker refuses wrongly typed arguments.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and((string) $error)->not->toContain($marker);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Isin::class && ($frame['function'] ?? '') === 'fake'));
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

it('records actual ISIN source and control construction dimensions without assignment promises', function (): void {
    requireIsinFaker();
    $manifest = json_decode(file_get_contents(dirname(__DIR__, 3).'/resources/registry/faker-quality.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $rows = array_values(array_filter($manifest['rows'], static fn (array $row): bool => $row['id'] === 'global.isin'));
    expect($rows)->toHaveCount(1);
    $row = $rows[0];
    expect($row['class'])->toBe(Isin::class)->and($row['fakeable'])->toBeTrue()
        ->and($row['quality_levels'])->toBe(['SOURCE_CONSTRAINED', 'CONTROL_CONSTRAINED'])
        ->and($row['formation_rules'])->not->toBeEmpty()->and($row['control_rules'])->not->toBeEmpty()
        ->and($row['missing_generation_reason'])->toBeNull()
        ->and($row['rng']['algorithm'])->toBe('mulberry32')->and($row['rng']['seed_normalization'])->toBe('uint32')
        ->and($row['rng']['explicit_seed_global_draws'])->toBe(0)->and($row['rng']['null_seed_global_draws'])->toBe(1)
        ->and($row['assignment'])->toBe([
            'issued' => false, 'unissued' => false, 'reserved' => false, 'unique' => false,
            'fictional' => false, 'holder_association' => false, 'current_status' => false,
        ]);
    $number = Isin::fake(seed: 42);
    $presenter = new IdentifierPresenter();
    expect($presenter->present($number, 'masked'))->toBe('D**********4')->not->toBe($number->compact())
        ->and($presenter->present($number, 'canonical'))->toBe($number->compact());
});
