<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\GH\OrganisationalTin;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified OrganisationalTin representations and boundaries', function (): void {
    expect(class_exists(OrganisationalTin::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/gh-organisational-tin.json');
    expect($rows)->toHaveCount(85);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(OrganisationalTin::check($row['input']))->toBe($reason)
            ->and(OrganisationalTin::isValid($row['input']))->toBe($row['valid']);
    }
    expect(OrganisationalTin::corroboration())->toBe([])
        ->and(method_exists(OrganisationalTin::class, 'fake'))->toBeTrue();
});

it('preserves canonical OrganisationalTin text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(OrganisationalTin::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(OrganisationalTin::class, 'V0200000000', 'v0200000000', 'P0000000000', GenericInvalidReason::InvalidComponent)))->toBeNull();
    $properties = array_values((array) OrganisationalTin::parse('v0200000000'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
