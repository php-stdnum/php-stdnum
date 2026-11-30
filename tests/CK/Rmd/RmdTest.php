<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CK\Rmd;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the CK RMD field and its boundaries', function (): void {
    expect(class_exists(Rmd::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ck-rmd.json');
    expect($rows)->toHaveCount(66);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Rmd::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Rmd::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Rmd::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Rmd::corroboration())->toBe([])
        ->and(method_exists(Rmd::class, 'fake'))->toBeTrue();
});

it('preserves the CK RMD field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Rmd::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Rmd::class, '00042', '00042', '000420', GenericInvalidReason::InvalidLength)))->toBeNull();
    $properties = array_values((array) Rmd::parse('00042'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
