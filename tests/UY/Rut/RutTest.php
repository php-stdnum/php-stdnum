<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;
use Stdnum\UY\Rut;

it('applies the source-qualified Rut representations and boundaries', function (): void {
    expect(class_exists(Rut::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/uy-rut.json');
    expect($rows)->toHaveCount(76);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Rut::check($row['input']))->toBe($reason)
            ->and(Rut::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Rut::corroboration())->toBe([])
        ->and(method_exists(Rut::class, 'fake'))->toBeTrue();
});

it('preserves canonical Rut text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(Rut::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Rut::class, '010000000010', '010000000010', '010000000020', GenericInvalidReason::InvalidComponent)))->toBeNull();
    $properties = array_values((array) Rut::parse('010000000010'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
