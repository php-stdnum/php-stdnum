<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\FR\Vat;
use Stdnum\GenericInvalidReason;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;

/** Synthetic controls come from the independent Python builder, never fake(). */
function frVatFakerVectors(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/faker-vectors.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)
        ->and($fixture['rows'])->toHaveCount(2008)->and($fixture['residues'])->toHaveCount(97)
        ->and($fixture['endpoints'])->toBe(['88100000009', '11999999998']);

    return $fixture;
}

/** Missing capability is an assertion failure before any absent method is called. */
function frVatGenerated(#[SensitiveParameter] array $arguments = []): Vat
{
    expect(is_subclass_of(Vat::class, Fakeable::class))->toBeTrue();
    expect(method_exists(Vat::class, 'fake'))->toBeTrue();
    try {
        return Vat::fake(...$arguments);
    } catch (Throwable $error) {
        test()->fail('French numeric structural generation must succeed: '.$error::class);
    }
}

/** Actual Luhn, with complete-nine-digit parity fixed independently of production. */
function frVatIndependentLuhn(string $siren): int
{
    $doubled = [0, 2, 4, 6, 8, 1, 3, 5, 7, 9];
    $sum = 0;
    foreach (str_split($siren) as $index => $digit) {
        $sum += $index % 2 === 1 ? $doubled[(int) $digit] : (int) $digit;
    }

    return $sum;
}

it('declares a typed sensitive French structural Faker with only seed and ignored now', function (): void {
    frVatGenerated(['seed' => 42]);
    $method = new ReflectionMethod(Vat::class, 'fake');
    expect($method->isPublic())->toBeTrue()->and($method->isStatic())->toBeTrue()
        ->and((string) $method->getReturnType())->toBe('static');
    $parameters = $method->getParameters();
    expect(array_map(static fn (ReflectionParameter $p): string => $p->getName(), $parameters))->toBe(['seed', 'now']);
    foreach ($parameters as $index => $parameter) {
        expect((string) $parameter->getType())->toBe(['?int', '?DateTimeImmutable'][$index])
            ->and($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull()
            ->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
});

it('matches independent French forward arithmetic over 2000 seeds with parse closure and repetition', function (): void {
    frVatGenerated(['seed' => 42]);
    $fixture = frVatFakerVectors();
    $keys = [];
    $controls = [];
    foreach (array_slice($fixture['rows'], 0, 2000) as $seed => $row) {
        expect($row[0])->toBe($seed);
        $generated = frVatGenerated(['seed' => $seed]);
        $raw = $generated->compact();
        expect($raw)->toBe($row[1])->and(preg_match('/\A[0-9]{2}[1-9][0-9]{8}\z/D', $raw))->toBe(1);
        $siren = substr($raw, 2);
        $key = (12 + 3 * ((int) $siren % 97)) % 97;
        expect(frVatIndependentLuhn($siren) % 10)->toBe(0)
            ->and(substr($raw, 0, 2))->toBe(sprintf('%02d', $key))
            ->and($generated->siren)->toBe($siren)->and($generated->key)->toBe(substr($raw, 0, 2))
            ->and(Vat::parse($raw)->compact())->toBe($raw)->and(Vat::check($raw))->toBeNull()
            ->and(frVatGenerated(['seed' => $seed])->compact())->toBe($raw);
        $keys[$key] = true;
        $controls[(int) $siren[8]] = true;
    }
    ksort($keys);
    ksort($controls);
    expect(array_keys($keys))->toBe(range(0, 96))->and(array_keys($controls))->toBe(range(0, 9));
});

it('covers every numeric French residue including zero key and all correct and incorrect numeric keys', function (): void {
    frVatGenerated(['seed' => 42]);
    foreach (frVatFakerVectors()['residues'] as [$residue, $siren, $key, $sum]) {
        expect((int) $siren % 97)->toBe($residue)->and(frVatIndependentLuhn($siren))->toBe($sum)
            ->and($sum % 10)->toBe(0)->and($key)->toBe((12 + 3 * $residue) % 97);
        for ($candidate = 0; $candidate <= 99; $candidate++) {
            $raw = sprintf('%02d', $candidate).$siren;
            expect(Vat::check($raw))->toBe($candidate === $key ? null : GenericInvalidReason::InvalidChecksum);
        }
    }
});

it('retains full width interior zeros and independently constructed French endpoints', function (): void {
    frVatGenerated(['seed' => 42]);
    foreach (frVatFakerVectors()['endpoints'] as $raw) {
        expect(strlen($raw))->toBe(11)->and(frVatIndependentLuhn(substr($raw, 2)) % 10)->toBe(0)
            ->and(Vat::parse($raw)->compact())->toBe($raw);
    }
    foreach (frVatFakerVectors()['rows'] as [$seed, $raw]) {
        if ((int) substr($raw, 0, 2) < 10) {
            expect($raw[0])->toBe('0')->and(strlen($raw))->toBe(11)
                ->and(frVatGenerated(['seed' => $seed])->compact())->toBe($raw);
        }
    }
});

it('pins fixed French seeds and positional signed extreme normalized argument behavior', function (): void {
    expect(frVatGenerated(['seed' => 42])->compact())->toBe('45640993374');
    $fixture = frVatFakerVectors();
    $rows = array_merge(array_slice($fixture['rows'], 0, 2), [$fixture['rows'][42]], array_slice($fixture['rows'], 2000));
    foreach ($rows as [$seed, $expected]) {
        $now = new DateTimeImmutable('1800-01-01T12:34:56-11:00');
        expect(frVatGenerated(['seed' => $seed, 'now' => $now])->compact())->toBe($expected)
            ->and(frVatGenerated([$seed, $now])->compact())->toBe($expected)
            ->and(frVatGenerated(['seed' => $seed & 0xFFFFFFFF])->compact())->toBe($expected);
    }
});

it('ignores supplied null omitted ordinary and extreme French clocks without inspection', function (): void {
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX)] as $now) {
        expect(frVatGenerated(['seed' => 42, 'now' => $now])->compact())->toBe('45640993374');
    }
    $clock = new class ('2026-11-09') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('French structural generation must not inspect now.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('French structural generation must not inspect now.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('French structural generation must not inspect now.');
        }
    };
    expect(frVatGenerated(['seed' => 42, 'now' => $clock])->compact())->toBe('45640993374');
});

it('preserves exact French global MT effects for explicit null omitted named and positional seeds', function (): void {
    frVatGenerated(['seed' => 42]);
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(618490);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(618490);
        frVatGenerated(['seed' => $seed]);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1900-01-01')]] as $arguments) {
        mt_srand(618490);
        $seed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(618490);
        $raw = frVatGenerated($arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)
            ->and($raw)->toBe(frVatGenerated(['seed' => $seed])->compact());
    }
});

it('retains French generated object identity canonical JSON and masked boundary output', function (): void {
    $generated = frVatGenerated(['seed' => 42]);
    $presenter = new IdentifierPresenter();
    expect((new IdentifierCodec('fr.vat'))->parse($generated)->compact())->toBe('45640993374')
        ->and($presenter->present($generated, 'canonical'))->toBe('45640993374')
        ->and($presenter->present($generated, 'masked'))->not->toBe('45640993374')->toContain('*')
        ->and($generated->jsonSerialize())->toBe('45640993374')->and((string) $generated)->toBe('45640993374');
});

it('protects French typed Faker argument traces and refuses unsupported named options before RNG', function (): void {
    frVatGenerated(['seed' => 42]);
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $needle = 'private-french-argument-19480572';
    try {
        foreach ([['seed' => [$needle]], ['now' => [$needle]], ['seed' => $needle], ['now' => $needle], ['seed' => new DateTimeImmutable('2026-11-09')]] as $arguments) {
            mt_srand(618490);
            $expected = mt_rand();
            mt_srand(618490);
            try {
                Vat::fake(...$arguments);
                test()->fail('Wrong French Faker argument types must fail.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and($error->getMessage())->not->toContain($needle)
                    ->and((string) $error)->not->toContain($needle);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Vat::class && ($frame['function'] ?? '') === 'fake'));
                expect($frames)->toHaveCount(1);
                foreach ($frames[0]['args'] as $argument) {
                    expect($argument)->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        foreach (['birthDate', 'reserved', 'key', 'siren', 'status'] as $option) {
            mt_srand(618490);
            $expected = mt_rand();
            mt_srand(618490);
            try {
                Vat::fake(...[$option => $needle]);
                test()->fail('French generation exposes only the documented construction options.');
            } catch (Error $error) {
                expect($error->getMessage())->toBe('Unknown named parameter $'.$option)->and(mt_rand())->toBe($expected);
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});

it('records French source constraints and corroborated control without assignment promises', function (): void {
    frVatGenerated(['seed' => 42]);
    $manifest = json_decode(file_get_contents(dirname(__DIR__, 3).'/resources/registry/faker-quality.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $rows = array_values(array_filter($manifest['rows'], static fn (array $row): bool => $row['id'] === 'fr.vat'));
    expect($rows)->toHaveCount(1);
    $row = $rows[0];
    expect($row['class'])->toBe(Vat::class)->and($row['fakeable'])->toBeTrue()
        ->and($row['quality_levels'])->toBe(['SOURCE_CONSTRAINED', 'CONTROL_CONSTRAINED'])
        ->and($row['control_applicability'])->toBe('ALL')->and($row['missing_generation_reason'])->toBeNull()
        ->and($row['clock']['policy'])->toBe('IGNORED')
        ->and($row['rng']['explicit_seed_global_draws'])->toBe(0)->and($row['rng']['null_seed_global_draws'])->toBe(1);
    expect(array_column($row['formation_rules'], 'evidence_grade'))->toContain('SOURCED')
        ->and(array_column($row['control_rules'], 'evidence_grade'))->toContain('CORROBORATED');
    expect($row['assignment'])->toBe(['issued' => false, 'unissued' => false, 'reserved' => false, 'unique' => false, 'fictional' => false, 'holder_association' => false, 'current_status' => false]);
});
