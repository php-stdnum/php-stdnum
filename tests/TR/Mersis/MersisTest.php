<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;
use Stdnum\TR\Mersis;

it('applies the source-qualified Mersis representations and boundaries', function (): void {
    expect(class_exists(Mersis::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/tr-mersis.json');
    expect($rows)->toHaveCount(31);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Mersis::check($row['input']))->toBe($reason)
            ->and(Mersis::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Mersis::corroboration())->toBe([])
        ->and(method_exists(Mersis::class, 'fake'))->toBeTrue();
});

it('preserves canonical Mersis text and masks every implicit disclosure surface', function (): void {
    expect(class_exists(Mersis::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Mersis::class, '0123456789000007', '0123456789000007', '012345678900000X', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Mersis::parse('0123456789000007'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
