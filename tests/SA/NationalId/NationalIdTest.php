<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\SA\NationalId;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified SA NationalId representations and boundaries', function (): void {
    expect(class_exists(NationalId::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/sa-national-id.json');
    expect($rows)->toHaveCount(43);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(NationalId::check($row['input']))->toBe($reason)
            ->and(NationalId::isValid($row['input']))->toBe($row['valid']);
    }
    expect(NationalId::corroboration())->toBe([])
        ->and(method_exists(NationalId::class, 'fake'))->toBeTrue();
});

it('preserves canonical SA NationalId text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(NationalId::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(NationalId::class, '1000000000', '1000000000', '2000000000', GenericInvalidReason::InvalidComponent)))->toBeNull();
    $properties = array_values((array) NationalId::parse('1000000000'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
