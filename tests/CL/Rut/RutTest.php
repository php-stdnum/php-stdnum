<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CL\Rut;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified Rut representations and boundaries', function (): void {
    expect(class_exists(Rut::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/cl-rut.json');
    expect($rows)->toHaveCount(326);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Rut::check($row['input']))->toBe($reason)
            ->and(Rut::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Rut::corroboration())->toBe([\Stdnum\Contract\Corroboration::Checksum])
        ->and(method_exists(Rut::class, 'fake'))->toBeTrue();
});

it('preserves canonical Rut text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(Rut::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Rut::class, '555555555', '55.555.555-5', '55.555.555-4', GenericInvalidReason::InvalidChecksum)))->toBeNull();
    $properties = array_values((array) Rut::parse('555555555'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('canonicalizes the compact lowercase RUT check letter', function (): void {
    expect(Rut::tryParse('9000k')?->compact())->toBe('9000K');
});
