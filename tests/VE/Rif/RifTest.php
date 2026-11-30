<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\BranchFaceted;
use Stdnum\GenericInvalidReason;
use Stdnum\Kind;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;
use Stdnum\VE\Rif;

it('checks the issuer-derived RIF vectors', function (): void {
    expect(class_exists(Rif::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ve-rif.json');
    expect($rows)->toHaveCount(85);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Outcome::of(fn () => Rif::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Rif::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Rif::tryParse($row['input']) !== null))->toBe($row['valid']);
    }
    expect(Rif::corroboration())->toBe([])
        ->and(method_exists(Rif::class, 'fake'))->toBeTrue();
});

it('preserves RIF explicitly and protects its implicit disclosure', function (): void {
    expect(class_exists(Rif::class))->toBeTrue();
    foreach (['v-00000000-0' => 'V000000000', 'j001000009' => 'J001000009', 'C-00000001-0' => 'C000000010'] as $spelling => $canonical) {
        expect(Outcome::of(fn () => Rif::parse((string) $spelling)->compact()))->toBe($canonical);
    }
    expect(Outcome::of(fn () => Disclosure::verify(Rif::class, 'V000000000', 'v-00000000-0', 'V-0000000-00', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Rif::parse('v-00000000-0'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('labels the Venezuelan RIF holder only when the accepted series establishes the facet', function (): void {
    foreach ([
        'V' => [Kind::Tax, Kind::Person],
        'E' => [Kind::Tax, Kind::Person],
        'P' => [Kind::Tax, Kind::Person],
        'J' => [Kind::Tax, Kind::Company],
        'G' => [Kind::Tax],
        'C' => [Kind::Tax],
    ] as $prefix => $kinds) {
        $number = Rif::tryParse($prefix.'000000000');
        expect($number)->toBeInstanceOf(BranchFaceted::class)
            ->and($number->kinds())->toBe($kinds);
    }
});
