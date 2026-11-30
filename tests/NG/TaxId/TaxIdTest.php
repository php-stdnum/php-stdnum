<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\NG\TaxId;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the Nigerian harmonised Tax ID against independent authority examples and synthetic boundaries', function (): void {
    expect(class_exists(TaxId::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ng-taxid.json');
    expect($rows)->toHaveCount(34);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(TaxId::check($row['input']))->toBe($reason)
            ->and(TaxId::isValid($row['input']))->toBe($row['valid']);
    }
    expect(TaxId::corroboration())->toBe([Corroboration::Checksum])
        ->and(method_exists(TaxId::class, 'fake'))->toBeFalse();
});

it('preserves the Nigerian harmonised Tax ID canonical digits and protects every disclosure surface', function (): void {
    expect(class_exists(TaxId::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(TaxId::class, '2511444152270', '2511444152270', '25-1-14-4415227-0', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $value = TaxId::parse('2511444152270');
    expect(array_values((array) $value))->toHaveCount(1)
        ->and(array_values((array) $value)[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
