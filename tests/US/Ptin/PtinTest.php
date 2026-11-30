<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;
use Stdnum\US\Ptin;

it('applies the source-qualified Ptin representations and boundaries', function (): void {
    expect(class_exists(Ptin::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/us-ptin.json');
    expect($rows)->toHaveCount(48);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Ptin::check($row['input']))->toBe($reason)
            ->and(Ptin::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Ptin::corroboration())->toBe([])
        ->and(method_exists(Ptin::class, 'fake'))->toBeTrue();
});

it('preserves canonical Ptin text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(Ptin::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Ptin::class, 'P12345678', 'p12345678', 'S12345678', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Ptin::parse('p12345678'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
