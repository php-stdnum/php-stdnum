<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\SG\Nric;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified Nric representations and boundaries', function (): void {
    expect(class_exists(Nric::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/sg-nric.json');
    expect($rows)->toHaveCount(62);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Nric::check($row['input']))->toBe($reason)
            ->and(Nric::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Nric::corroboration())->toBe([])
        ->and(method_exists(Nric::class, 'fake'))->toBeFalse();
});

it('preserves canonical Nric text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(Nric::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Nric::class, 'S0000000Q', 's0000000q', 'F0000000Q', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Nric::parse('s0000000q'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
