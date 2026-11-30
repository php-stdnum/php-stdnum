<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\GenericInvalidReason;
use Stdnum\IN\Udyam;
use Stdnum\IN\UdyamFormat;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified Udyam representations and boundaries', function (): void {
    expect(class_exists(Udyam::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/in-udyam.json');
    expect($rows)->toHaveCount(180);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Udyam::check($row['input']))->toBe($reason)
            ->and(Udyam::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Udyam::corroboration())->toBe([])
        ->and(is_subclass_of(Udyam::class, Fakeable::class))->toBeTrue();
});

it('preserves canonical Udyam text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(Udyam::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Udyam::class, 'UDYAMZZ010000042', 'udyam-zz-01-0000042', 'UDYAM-Z1-01-0000042', GenericInvalidReason::InvalidFormat)))->toBeNull();
    expect(Udyam::parse('UDYAMZZ010000042')->format(UdyamFormat::Separated))->toBe('UDYAM-ZZ-01-0000042');
    $properties = array_values((array) Udyam::parse('UDYAMZZ010000042'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
