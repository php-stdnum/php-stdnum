<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;
use Stdnum\ZA\Vat;

it('validates the qualified Vat field and its boundaries', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/za-vat.json');
    expect($rows)->toHaveCount(77);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? $row['input'] : null;
        expect(Outcome::of(fn () => Vat::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Vat::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Vat::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Vat::corroboration())->toBe([Corroboration::Checksum]);
});

it('preserves the Vat field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Vat::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Vat::class, '4291163592', "4291163592", 'ZA4291163592', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Vat::parse('4291163592'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
