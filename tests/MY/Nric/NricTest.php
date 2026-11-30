<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\MY\Nric;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;

beforeEach(function (): void {
    expect(class_exists(Nric::class))->toBeTrue();
});

it('preserves the official IRBM NRIC examples and century-ambiguous calendar boundaries', function (): void {
    // First two are the two labelled NRIC examples in IRBM section 2, Malaysian National Registration Identity Card number.
    foreach ([
        '770625-01-5324' => '770625015324', '830913-13-5679' => '830913135679',
        '000229-00-0000' => '000229000000', '040229-82-9999' => '040229829999',
        '991231-71-0000' => '991231710000', '000101-99-9999' => '000101999999',
    ] as $grouped => $canonical) {
        foreach ([$canonical, $grouped] as $input) {
            expect(Nric::check($input))->toBeNull()
                ->and(Outcome::of(fn () => Nric::parse($input)->compact()))->toBe($canonical);
        }
    }
    expect(Nric::corroboration())->toBe([])
        ->and(method_exists(Nric::class, 'fake'))->toBeTrue();
});

it('constructs both 1985 calendar endpoints in the Johor NRIC profile', function (): void {
    // Independent integer-PRNG and Gregorian reference in tests/Faker/NativeProfiles.
    foreach ([
        42 => '850808014482',
        -1831565813 => '850101012664',
        394144346 => '851231013562',
    ] as $seed => $expected) {
        expect(Nric::check($expected))->toBeNull();
        $number = Outcome::of(fn () => Nric::fake(seed: $seed));
        expect($number)->toBeInstanceOf(Nric::class)
            ->and($number->compact())->toBe($expected);
    }
});

it('distinguishes NRIC alphabet, width and impossible month or day', function (): void {
    foreach (['', ' 770625015324', "770625015324\n", '１２３４５６７８９０１２', '770625–01–5324',
        '770625 01 5324', '770625-01-532', '770625-015324', '77062501-5324', '77062-501-5324',
        '770625-0-15324', '770625-001-324', '770625-01--5324', '770625-01-5324-'] as $value) {
        expect(Nric::check($value))->toBe(GenericInvalidReason::InvalidFormat);
    }
    for ($i = 0; $i < 12; $i++) {
        expect(Nric::check(substr_replace('770625015324', 'A', $i, 1)))->toBe(GenericInvalidReason::InvalidFormat);
    }
    foreach (['1', '77062501532', '7706250153240', str_repeat('0', 128)] as $value) {
        expect(Nric::check($value))->toBe(GenericInvalidReason::InvalidLength);
    }
    foreach (['000000000000', '000100000000', '001301000000', '000132000000', '010229000000',
        '000230000000', '000431000000', '980229000000', '991100000000', '990000-00-0000'] as $value) {
        expect(Nric::check($value))->toBe(GenericInvalidReason::InvalidDate);
    }
    expect(Nric::check(str_repeat('0', 129)))->toBe(InputRejection::TooLarge);
});

it('fully masks the NRIC while its explicit raw accessor preserves significant zeros', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(Nric::class, '000229000000', '000229-00-0000', '010229000000', GenericInvalidReason::InvalidDate)))->toBeNull();
    $storage = array_values((array) Nric::parse('000229000000'));
    expect($storage)->toHaveCount(1)->and($storage[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
