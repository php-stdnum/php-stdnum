<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\EG\Tn;
use Stdnum\GenericInvalidReason;
use Stdnum\Kind;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('validates the qualified Tn field and its boundaries', function (): void {
    expect(class_exists(Tn::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/eg-tn.json');
    expect($rows)->toHaveCount(46);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        $expected = $row['valid'] ? str_replace('-', '', strtr($row['input'], [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ])) : null;
        expect(Outcome::of(fn () => Tn::check($row['input'])))->toBe($reason)
            ->and(Outcome::of(fn () => Tn::isValid($row['input'])))->toBe($row['valid'])
            ->and(Outcome::of(fn () => Tn::tryParse($row['input'])?->compact()))->toBe($expected);
    }
    expect(Tn::corroboration())->toBe([])
        ->and(method_exists(Tn::class, 'fake'))->toBeTrue();
});

it('preserves the Tn field under explicit disclosure and redacts diagnostic surfaces', function (): void {
    expect(class_exists(Tn::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Tn::class, '123456789', '١٢٣-٤٥٦-٧٨٩', '123-45-6789', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Tn::parse('١٢٣-٤٥٦-٧٨٩'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});

it('declares both taxpayer holder classes and the unified VAT purpose', function (): void {
    $attribute = (new ReflectionClass(Tn::class))->getAttributes(NumberType::class)[0]->newInstance();
    expect($attribute->kinds())->toBe([Kind::Tax, Kind::Company, Kind::Person, Kind::Vat]);
});
