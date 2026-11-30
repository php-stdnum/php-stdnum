<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\EC\Ruc;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('applies the source-qualified Ruc representations and boundaries', function (): void {
    expect(class_exists(Ruc::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ec-ruc.json');
    expect($rows)->toHaveCount(66);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Ruc::check($row['input']))->toBe($reason)
            ->and(Ruc::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Ruc::corroboration())->toBe([])
        ->and(method_exists(Ruc::class, 'fake'))->toBeTrue();
});

it('preserves canonical Ruc text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(Ruc::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Ruc::class, '0090000000001', '0090000000001', '0090000000002', GenericInvalidReason::InvalidComponent)))->toBeNull();
    $properties = array_values((array) Ruc::parse('0090000000001'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
