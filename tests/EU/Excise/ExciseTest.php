<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\EU\Excise;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the Excise grammar against independent issuing authority fixtures', function (): void {
    expect(class_exists(Excise::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/eu-excise.json');
    expect($rows)->toHaveCount(71);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Excise::check($row['input']))->toBe($reason)
            ->and(Excise::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Excise::corroboration())->toBe([])
        ->and(method_exists(Excise::class, 'fake'))->toBeTrue();
});

it('preserves the complete Excise and protects every disclosure surface', function (): void {
    expect(class_exists(Excise::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Excise::class, 'DK31175143300', 'DK31175143300', 'DK3117514330!', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Excise::parse('DK31175143300'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('draws each Danish EMCS test operator from its source position using the first seeded draw', function (): void {
    expect(class_exists(Excise::class))->toBeTrue();
    $cases = [
        42 => 'DK82070478200',
        -1 => 'DK99025875100',
        0 => 'DK99025875300',
        2 => 'DK31174341200',
        3 => 'DK99025875200',
        4 => 'DK82070486100',
        6 => 'DK82065849200',
        7 => 'DK31175143300',
        8 => 'DK31174279300',
        12 => 'DK82065873300',
        14 => 'DK82065849300',
    ];
    foreach ($cases as $seed => $expected) {
        expect(Outcome::of(fn () => Excise::fake(seed: $seed, now: new DateTimeImmutable('2000-01-01'))->compact()))->toBe($expected);
    }
});
