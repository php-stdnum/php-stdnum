<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Fakeable;
use Stdnum\GenericInvalidReason;
use Stdnum\GR\Vat;
use Stdnum\Integration\IdentifierCodec;
use Stdnum\Integration\IdentifierPresenter;
use Stdnum\Integration\InputTypeException;

/** Capability failures remain assertion RED instead of missing-method errors. */
function grStructuralGenerated(#[SensitiveParameter] array $arguments = []): Vat
{
    expect(is_subclass_of(Vat::class, Fakeable::class))->toBeTrue();
    expect(method_exists(Vat::class, 'fake'))->toBeTrue();
    try {
        return Vat::fake(...$arguments);
    } catch (Throwable $error) {
        test()->fail('Greek structural construction must succeed: '.$error::class);
    }
}

function grStructuralExpectations(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/faker-expectations.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['id'])->toBe('gr.vat')
        ->and($fixture['rows'])->toHaveCount(2008)->and($fixture['residues'])->toHaveCount(11)
        ->and($fixture['endpoints'])->toHaveCount(6);

    return $fixture;
}

/** Explicit scalar products are independent of the production doubling recurrence. */
function grStructuralWeightedTotal(string $body): int
{
    expect($body)->toHaveLength(8);

    return (int) $body[0] * 256 + (int) $body[1] * 128 + (int) $body[2] * 64
        + (int) $body[3] * 32 + (int) $body[4] * 16 + (int) $body[5] * 8
        + (int) $body[6] * 4 + (int) $body[7] * 2;
}

it('declares only sensitive nullable seed and ignored now on the Greek structural Faker', function (): void {
    expect(is_subclass_of(Vat::class, Fakeable::class))->toBeTrue();
    expect(method_exists(Vat::class, 'fake'))->toBeTrue();
    $method = new ReflectionMethod(Vat::class, 'fake');
    expect($method->isPublic())->toBeTrue()->and($method->isStatic())->toBeTrue()
        ->and((string) $method->getReturnType())->toBe('static');
    $parameters = $method->getParameters();
    expect(array_map(static fn (ReflectionParameter $parameter): string => $parameter->getName(), $parameters))->toBe(['seed', 'now']);
    foreach ($parameters as $index => $parameter) {
        expect((string) $parameter->getType())->toBe(['?int', '?DateTimeImmutable'][$index])
            ->and($parameter->isOptional())->toBeTrue()->and($parameter->getDefaultValue())->toBeNull()
            ->and($parameter->getAttributes(SensitiveParameter::class))->toHaveCount(1);
    }
    expect(Vat::corroboration())->toBe([Corroboration::Checksum]);
});

it('matches independent Greek prefix tail and control arithmetic for seeds zero through 1999', function (): void {
    $fixture = grStructuralExpectations();
    $seenPrefixes = [];
    $seenResidues = [];
    $seenLeadingZeroTail = false;
    $now = new DateTimeImmutable('2026-11-09T12:34:56+03:00');
    foreach (array_slice($fixture['rows'], 0, 2000) as $seed => [$expectedSeed, $expected]) {
        expect($expectedSeed)->toBe($seed);
        $generated = grStructuralGenerated(['seed' => $seed, 'now' => $now]);
        $raw = $generated->compact();
        $sum = grStructuralWeightedTotal(substr($raw, 0, 8));
        expect($raw)->toBe($expected)->and(preg_match('/\A[789][0-9]{8}\z/D', $raw))->toBe(1)
            ->and((int) $raw[8])->toBe(($sum % 11) % 10)
            ->and(Vat::parse($raw)->compact())->toBe($raw)->and(Vat::check($raw))->toBeNull()
            ->and(grStructuralGenerated(['seed' => $seed, 'now' => $now])->compact())->toBe($raw);
        $seenPrefixes[$raw[0]] = true;
        $seenResidues[$sum % 11] = true;
        $seenLeadingZeroTail = $seenLeadingZeroTail || $raw[1] === '0';
    }
    ksort($seenPrefixes);
    ksort($seenResidues);
    expect(array_keys($seenPrefixes))->toBe([7, 8, 9])->and(array_keys($seenResidues))->toBe(range(0, 10))
        ->and($seenLeadingZeroTail)->toBeTrue();
});

it('pins Greek control residue zero and ten and every other residue before generator use', function (): void {
    grStructuralGenerated(['seed' => 42]);
    $rows = grStructuralExpectations()['residues'];
    expect($rows)->toBe([
        ['700000060', 1804, 0], ['700000011', 1794, 1], ['700000072', 1806, 2],
        ['700000023', 1796, 3], ['700000084', 1808, 4], ['700000035', 1798, 5],
        ['700000096', 1810, 6], ['700000047', 1800, 7], ['700000188', 1812, 8],
        ['700000059', 1802, 9], ['700000000', 1792, 10],
    ]);
    foreach ($rows as [$value, $sum, $residue]) {
        expect(grStructuralWeightedTotal(substr($value, 0, 8)))->toBe($sum)
            ->and($sum % 11)->toBe($residue)->and((int) $value[8])->toBe($residue % 10)
            ->and(Vat::check($value))->toBeNull();
        for ($digit = 0; $digit < 10; $digit++) {
            $candidate = substr($value, 0, 8).$digit;
            expect(Vat::check($candidate))->toBe($digit === $residue % 10 ? null : GenericInvalidReason::InvalidChecksum);
        }
    }
});

it('constructs both mathematical endpoints for each Greek entity shaped series with canonical width', function (): void {
    grStructuralGenerated(['seed' => 42]);
    $rows = grStructuralExpectations()['endpoints'];
    expect(array_column($rows, 0))->toBe(['700000000', '799999998', '800000002', '899999990', '900000005', '999999993']);
    foreach ($rows as [$value, $sum, $residue]) {
        expect(grStructuralWeightedTotal(substr($value, 0, 8)))->toBe($sum)
            ->and($sum % 11)->toBe($residue)->and((int) $value[8])->toBe($residue % 10)
            ->and(Vat::parse($value)->compact())->toBe($value)
            ->and(Vat::parse('EL'.$value)->compact())->toBe($value)
            ->and(Vat::parse('GR'.$value)->compact())->toBe($value);
    }
    // The generator's bounded domain does not impose a new parser restriction.
    expect(Vat::parse('60000009')->compact())->toBe('060000009')
        ->and(Vat::check('000000000'))->toBeNull()->and(Vat::check('600000007'))->toBeNull();
});

it('pins fixed Greek seed outputs and signed normalized extreme named and positional calls', function (): void {
    expect(grStructuralGenerated(['seed' => 42])->compact())->toBe('844829057');
    $fixture = grStructuralExpectations();
    $rows = array_merge(array_slice($fixture['rows'], 0, 2), [$fixture['rows'][42]], array_slice($fixture['rows'], 2000));
    foreach ($rows as [$seed, $expected]) {
        $now = new DateTimeImmutable('1850-01-01T00:00:00Z');
        expect(grStructuralGenerated(['seed' => $seed, 'now' => $now])->compact())->toBe($expected)
            ->and(grStructuralGenerated([$seed, $now])->compact())->toBe($expected)
            ->and(grStructuralGenerated(['seed' => $seed & 0xFFFFFFFF])->compact())->toBe($expected);
    }
});

it('ignores every supplied Greek clock without inspecting it and uses no temporal policy', function (): void {
    foreach ([null, new DateTimeImmutable('1800-01-01'), new DateTimeImmutable('9999-12-31T23:59:59-12:00'), new DateTimeImmutable('@'.PHP_INT_MIN), new DateTimeImmutable('@'.PHP_INT_MAX)] as $now) {
        expect(grStructuralGenerated(['seed' => 42, 'now' => $now])->compact())->toBe('844829057');
    }
    $clock = new class ('2026-11-09') extends DateTimeImmutable {
        public function format(string $format): string
        {
            throw new LogicException('The structural Greek Faker must never format now.');
        }

        public function getTimestamp(): int
        {
            throw new LogicException('The structural Greek Faker must never read now.');
        }

        public function setTimezone(DateTimeZone $timezone): static
        {
            throw new LogicException('The structural Greek Faker must never normalize now.');
        }
    };
    expect(grStructuralGenerated(['seed' => 42, 'now' => $clock])->compact())->toBe('844829057')
        ->and(grStructuralGenerated(['seed' => 42])->compact())->toBe('844829057');
});

it('preserves exact global MT effects for explicit null omitted named and positional Greek seeds', function (): void {
    foreach ([0, 42, -42, PHP_INT_MIN, PHP_INT_MAX] as $seed) {
        mt_srand(618490);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(618490);
        grStructuralGenerated(['seed' => $seed]);
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected);
    }
    foreach ([[], ['seed' => null], [null, null], ['now' => new DateTimeImmutable('1900-01-01')]] as $arguments) {
        mt_srand(618490);
        $selectedSeed = mt_rand(0, 0x7FFFFFFF);
        $expected = [mt_rand(), mt_rand(), mt_rand()];
        mt_srand(618490);
        $value = grStructuralGenerated($arguments)->compact();
        expect([mt_rand(), mt_rand(), mt_rand()])->toBe($expected)
            ->and($value)->toBe(grStructuralGenerated(['seed' => $selectedSeed])->compact());
    }
});

it('keeps generated Greek values in their exact registered object and masked generic boundary', function (): void {
    $generated = grStructuralGenerated(['seed' => 42]);
    $codec = new IdentifierCodec('gr.vat');
    $presenter = new IdentifierPresenter();
    expect($generated::class)->toBe(Vat::class)->and($generated->value())->toBe('844829057')
        ->and($generated->jsonSerialize())->toBe('844829057')->and((string) $generated)->toBe('844829057')
        ->and($codec->parse($generated)->compact())->toBe('844829057')
        ->and($presenter->present($generated, 'canonical'))->toBe('844829057')
        ->and($presenter->present($generated, 'masked'))->toContain('*')->not->toBe('844829057');
    $wrong = new Stdnum\CA\BusinessNumber('012345678');
    try {
        $codec->parse($wrong);
        test()->fail('A generated Greek VAT must keep its exact selected type.');
    } catch (InputTypeException $error) {
        expect($error->reason)->toBe('wrong_identifier_type')->and($error->getMessage())->not->toContain($wrong->compact());
    }
});

it('protects actual Greek Faker TypeError arguments and refuses invented selectors before RNG', function (): void {
    grStructuralGenerated(['seed' => 42]);
    $oldArgs = ini_set('zend.exception_ignore_args', '0');
    $oldLength = ini_set('zend.exception_string_param_max_len', '1000000');
    $needle = 'private-greek-selector-19480572';
    try {
        foreach ([['seed' => [$needle]], ['now' => [$needle]], ['seed' => $needle], ['now' => $needle], ['seed' => new Stdnum\CA\BusinessNumber('012345678')]] as $arguments) {
            mt_srand(618490);
            $expected = mt_rand();
            mt_srand(618490);
            try {
                Vat::fake(...$arguments);
                test()->fail('Wrong Greek Faker argument types must be refused.');
            } catch (TypeError $error) {
                expect(mt_rand())->toBe($expected)->and($error->getMessage())->not->toContain($needle);
                $frames = array_values(array_filter($error->getTrace(), static fn (array $frame): bool => ($frame['class'] ?? '') === Vat::class && ($frame['function'] ?? '') === 'fake'));
                expect($frames)->toHaveCount(1);
                foreach ($frames[0]['args'] as $argument) {
                    expect($argument)->toBeInstanceOf(SensitiveParameterValue::class);
                }
            }
        }
        foreach (['birthDate', 'sex', 'legalForm', 'reserved', 'status'] as $option) {
            mt_srand(618490);
            $expected = mt_rand();
            mt_srand(618490);
            try {
                Vat::fake(...[$option => $needle]);
                test()->fail('Greek Faker must expose no invented selector.');
            } catch (Error $error) {
                expect($error->getMessage())->toBe('Unknown named parameter $'.$option)->and(mt_rand())->toBe($expected);
            }
        }
    } finally {
        ini_set('zend.exception_ignore_args', $oldArgs);
        ini_set('zend.exception_string_param_max_len', $oldLength);
    }
});

it('reports sourced Greek prefix construction separately from corroborated controls and issuer status', function (): void {
    $manifest = json_decode(file_get_contents(dirname(__DIR__, 3).'/resources/registry/faker-quality.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    $rows = array_column($manifest['rows'], null, 'id');
    $row = $rows['gr.vat'];
    expect($row['fakeable'])->toBeTrue()->and($row['quality_levels'])->toBe(['SOURCE_CONSTRAINED', 'CONTROL_CONSTRAINED'])
        ->and($row['missing_generation_reason'])->toBeNull()->and($row['control_applicability'])->toBe('ALL')
        ->and(array_column($row['formation_rules'], 'evidence_grade'))->toContain('SOURCED')
        ->and(array_unique(array_column($row['control_rules'], 'evidence_grade')))->toBe(['CORROBORATED'])
        ->and($row['clock']['policy'])->toBe('IGNORED')->and($row['rng']['explicit_seed_global_draws'])->toBe(0)
        ->and($row['rng']['null_seed_global_draws'])->toBe(1)
        ->and(array_values($row['assignment']))->toBe(array_fill(0, 7, false));
});
