<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\NG\JtbTin;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified historical JTB TIN field and its boundaries', function (): void {
    expect(class_exists(JtbTin::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ng-jtb-tin.json');
    expect($rows)->toHaveCount(36);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => JtbTin::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => JtbTin::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => JtbTin::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(JtbTin::corroboration())->toBe([])
        ->and(method_exists(JtbTin::class, 'fake'))->toBeTrue();
});

it('preserves the historical JTB TIN field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(JtbTin::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(JtbTin::class, '0000000042', '0000000042', '000000004X', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) JtbTin::parse('0000000042'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
