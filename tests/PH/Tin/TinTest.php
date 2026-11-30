<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\PH\Tin;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('checks the Philippine TIN proper against independent authority examples and synthetic boundaries', function (): void {
    expect(class_exists(Tin::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ph-tin.json');
    expect($rows)->toHaveCount(34);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Tin::check($row['input']))->toBe($reason)
            ->and(Tin::isValid($row['input']))->toBe($row['valid']);
    }
    expect(Tin::corroboration())->toBe([])
        ->and(method_exists(Tin::class, 'fake'))->toBeTrue();
});

it('preserves the Philippine TIN proper canonical digits and protects every disclosure surface', function (): void {
    expect(class_exists(Tin::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Tin::class, '000001002', '000-001-002', '000-001-002-000', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $value = Tin::parse('000-001-002');
    expect(array_values((array) $value))->toHaveCount(1)
        ->and(array_values((array) $value)[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
