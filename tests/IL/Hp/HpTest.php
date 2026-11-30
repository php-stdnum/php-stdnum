<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\IL\Hp;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the issuer-derived il-hp vectors', function (): void {
    expect(class_exists(Hp::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/il-hp.json');
    expect($rows)->toHaveCount(164);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Outcome::of(fn () => Hp::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Hp::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Hp::tryParse($row['input']) !== null))->toBe($row['valid']);
    }
    expect(Hp::corroboration())->toBe([Corroboration::Checksum])
        ->and(method_exists(Hp::class, 'fake'))->toBeTrue();
});

it('preserves il-hp explicitly and protects its implicit disclosure', function (): void {
    expect(class_exists(Hp::class))->toBeTrue();
    foreach (['510000003' => true, '510000000' => false, '520014465' => true, '520014464' => false] as $digits => $verified) {
        $number = Hp::parse((string) $digits);
        expect($number->corroborations())->toBe($verified ? [Corroboration::Checksum] : []);
    }
    expect(Hp::parse('59-100000-9')->compact())->toBe('591000009');
    expect(Outcome::of(fn () => Disclosure::verify(Hp::class, '510000003', '51-000000-3', '53-000000-0', GenericInvalidReason::InvalidComponent)))->toBeNull();
    $properties = array_values((array) Hp::parse('51-000000-3'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
