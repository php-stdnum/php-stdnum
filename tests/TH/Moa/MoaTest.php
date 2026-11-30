<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;
use Stdnum\TH\Moa;

it('validates the qualified Moa field and its boundaries', function (): void {
    expect(class_exists(Moa::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/th-moa.json');
    expect($rows)->toHaveCount(92);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? str_replace(' ', '', $row['input']) : null;
        expect(Outcome::of(fn () => Moa::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Moa::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Moa::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Moa::corroboration())->toBe([])
        ->and(method_exists(Moa::class, 'fake'))->toBeTrue();
});

it('preserves the Moa field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Moa::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Moa::class, '0104569000018', '0 10 4 569 00001 8', '1104569000018', GenericInvalidReason::InvalidComponent)))->toBeNull();
    $properties = array_values((array) Moa::parse('0 10 4 569 00001 8'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
