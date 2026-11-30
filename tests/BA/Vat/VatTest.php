<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BA\Vat;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified BA Vat field and its boundaries', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/ba-vat.json');
    expect($rows)->toHaveCount(44);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Vat::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Vat::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Vat::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Vat::corroboration())->toBe([])
        ->and(method_exists(Vat::class, 'fake'))->toBeTrue();
});

it('preserves the BA Vat field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Vat::class, '100000000017', '100000000017', '10000000001X', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Vat::parse('100000000017'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
