<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CR\Cpf;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Cpf field and its boundaries', function (): void {
    expect(class_exists(Cpf::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/cr-cpf.json');
    expect($rows)->toHaveCount(110);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Outcome::of(fn () => Cpf::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Cpf::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Cpf::tryParse($row['input']) !== null))->toBe($row['valid']);
    }
    expect(Cpf::corroboration())->toBe([])
        ->and(method_exists(Cpf::class, 'fake'))->toBeTrue();
});

it('preserves the Cpf field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Cpf::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Cpf::class, '900010002', '09-0001-0002', '9-0001 0002', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Cpf::parse('09-0001-0002'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('discloses the nine-digit civil number for each qualified register presentation', function (): void {
    expect(class_exists(Cpf::class))->toBeTrue();
    foreach ([
        ['8-1-2', '800010002'],
        ['8-010-1000', '800101000'],
        ['8 0010 0100', '800100100'],
        ['0800010002', '800010002'],
        ['08-0001-0002', '800010002'],
        ['080001000236', '800010002'],
        ['909990001', '909990001'],
    ] as [$presentation, $canonical]) {
        expect(Outcome::of(fn () => Cpf::parse($presentation)->compact()))->toBe($canonical);
    }
});
