<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\EG\NationalId;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified EG NationalId representations and boundaries', function (): void {
    expect(class_exists(NationalId::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/eg-national-id.json');
    expect($rows)->toHaveCount(42);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(NationalId::check($row['input']))->toBe($reason)
            ->and(NationalId::isValid($row['input']))->toBe($row['valid']);
    }
    expect(NationalId::corroboration())->toBe([])
        ->and(method_exists(NationalId::class, 'fake'))->toBeTrue();
});

it('preserves canonical EG NationalId text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(NationalId::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(NationalId::class, '00000000000000', '00000000000000', '0000000000000X', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) NationalId::parse('00000000000000'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
