<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Global\Eic;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the Eic grammar against independent issuing authority fixtures', function (): void {
    expect(class_exists(Eic::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/global-eic.json');
    expect($rows)->toHaveCount(239);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Eic::check($row['input']))->toBe($reason)
            ->and(Eic::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Eic::corroboration())->toBe([Corroboration::Checksum])
        ->and(method_exists(Eic::class, 'fake'))->toBeFalse();
});

it('preserves the complete Eic and protects every disclosure surface', function (): void {
    expect(class_exists(Eic::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Eic::class, '11XRWENET12345-2', '11XRWENET12345-2', '11XRWENET12345-3', GenericInvalidReason::InvalidChecksum)))->toBeNull();
    $properties = array_values((array) Eic::parse('11XRWENET12345-2'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
