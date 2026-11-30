<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\FO\Vn;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Vn field and its boundaries', function (): void {
    expect(class_exists(Vn::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/fo-vn.json');
    expect($rows)->toHaveCount(46);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Vn::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Vn::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Vn::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Vn::corroboration())->toBe([])
        ->and(method_exists(Vn::class, 'fake'))->toBeTrue();
});

it('preserves the Vn field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Vn::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Vn::class, '000042', '000042', '0000X2', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Vn::parse('000042'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
