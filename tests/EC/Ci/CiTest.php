<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\EC\Ci;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Ci field and its boundaries', function (): void {
    expect(class_exists(Ci::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ec-ci.json');
    expect($rows)->toHaveCount(62);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? str_replace('-', '', $row['input']) : null;
        expect(Outcome::of(fn () => Ci::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Ci::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Ci::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Ci::corroboration())->toBe([])
        ->and(method_exists(Ci::class, 'fake'))->toBeTrue();
});

it('preserves the Ci field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Ci::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Ci::class, '3000000001', '300000000-1', '3000000A01', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Ci::parse('300000000-1'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
