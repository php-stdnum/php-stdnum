<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Tests\Faker\FrGrEuVat;

use DateTimeImmutable;
use Stdnum\CY\Vat as CypriotVat;
use Stdnum\EU\Vat;
use Stdnum\FR\Vat as FrenchVat;
use Stdnum\GR\Vat as GreekVat;
use Stdnum\Iso;
use Stdnum\MT\Vat as MalteseVat;
use Stdnum\Registry\FakerQualityGenerator;
use Throwable;

it('activates exactly the French and Greek national delegation paths', function (string $country, string $class, Iso $iso, string $prefix): void {
    $now = new DateTimeImmutable('2026-06-15');
    try {
        $number = Vat::fake(country: $country, seed: 42, now: $now);
    } catch (Throwable $exception) {
        $number = $exception::class;
    }
    // An absent national Faker is an assertion RED, not an undefined-method error.
    expect($number)->toBeInstanceOf(Vat::class);
    $national = $class::fake(seed: 42, now: $now);
    expect($number->value())->toBe($prefix.$national->value())
        ->and($number->delegateType())->toBe($class)
        ->and($number->country)->toBe($iso)
        ->and($number->prefix)->toBe($prefix)
        ->and(Vat::parse($number->value(), $now)->value())->toBe($number->value());
})->with([
    ['FR', FrenchVat::class, Iso::FR, 'FR'],
    ['fr', FrenchVat::class, Iso::FR, 'FR'],
    ['GR', GreekVat::class, Iso::GR, 'EL'],
    ['EL', GreekVat::class, Iso::GR, 'EL'],
    ['gr', GreekVat::class, Iso::GR, 'EL'],
    ['el', GreekVat::class, Iso::GR, 'EL'],
]);

it('adds no dispatcher draw for explicit or global seeds on the new delegates', function (string $country, string $class, string $prefix): void {
    try {
        $value = Vat::fake(country: $country, seed: 0)->value();
    } catch (Throwable $exception) {
        $value = $exception::class;
    }
    expect($value)->toStartWith($prefix);
    foreach ([0, 42, -1, PHP_INT_MIN, PHP_INT_MAX, null] as $seed) {
        mt_srand(7601);
        $expected = $class::fake(seed: $seed)->value();
        $next = [mt_rand(), mt_rand()];
        mt_srand(7601);
        expect(Vat::fake($country, $seed)->value())->toBe($prefix.$expected)
            ->and([mt_rand(), mt_rand()])->toBe($next);
    }
    mt_srand();
})->with([
    ['FR', FrenchVat::class, 'FR'],
    ['GR', GreekVat::class, 'EL'],
    ['EL', GreekVat::class, 'EL'],
]);

it('forwards Cyprus and Malta fixture seeds without another country or global draw', function (string $country, string $class): void {
    $now = new DateTimeImmutable('1899-12-31');
    $expected = json_decode(file_get_contents(__DIR__.'/FiniteCompletion/expected.generated.json'), true, flags: JSON_THROW_ON_ERROR)[strtolower($country).'.vat'];
    foreach ($expected['anchors'] as [$seed, $hash]) {
        mt_srand(1201);
        $next = mt_rand();
        mt_srand(1201);
        try {
            $number = Vat::fake(country: strtolower($country), seed: $seed, now: $now);
        } catch (Throwable $exception) {
            $number = $exception::class;
        }
        expect($number)->toBeInstanceOf(Vat::class);
        expect($number->delegateType())->toBe($class)
            ->and($number->prefix)->toBe($country)
            ->and($number->country->value)->toBe($country)
            ->and(hash('sha256', $number->existenceNationalNumber()))->toBe($hash)
            ->and($number->value() === $country.$class::fake(seed: $seed, now: $now)->value())->toBeTrue()
            ->and(mt_rand())->toBe($next);
    }
    foreach ([[], ['seed' => null]] as $options) {
        mt_srand(1201);
        $selected = mt_rand(0, 0x7FFFFFFF);
        $after = mt_rand();
        mt_srand(1201);
        $number = Vat::fake(...['country' => $country, 'now' => $now, ...$options]);
        expect(mt_rand())->toBe($after)
            ->and($number->value() === $country.$class::fake(seed: $selected, now: $now)->value())->toBeTrue();
    }
    mt_srand();
})->with([['CY', CypriotVat::class], ['MT', MalteseVat::class]]);

it('reports bounded source and control construction while preserving corroborated equations', function (string $id): void {
    $rows = array_column((new FakerQualityGenerator())->build()['rows'], null, 'id');
    $row = $rows[$id];
    expect($row['fakeable'])->toBeTrue()
        ->and($row['quality_levels'])->toBe(['SOURCE_CONSTRAINED', 'CONTROL_CONSTRAINED'])
        ->and($row['control_applicability'])->toBe('ALL')
        ->and($row['clock']['policy'])->toBe('IGNORED')
        ->and($row['missing_generation_reason'])->toBeNull()
        ->and(array_column($row['formation_rules'], 'evidence_grade'))->toContain('SOURCED')
        ->and(array_column($row['control_rules'], 'evidence_grade'))->toContain('CORROBORATED');
    foreach ($row['assignment'] as $guarantee) {
        expect($guarantee)->toBeFalse();
    }
    $country = $id === 'fr.vat' ? 'FR' : 'GR';
    expect($rows['eu.vat']['delegate_profiles'][$country]['type'] ?? null)->toBe($id);
})->with(['fr.vat', 'gr.vat']);
