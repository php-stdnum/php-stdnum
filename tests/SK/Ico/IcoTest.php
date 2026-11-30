<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\SK\Ico;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;

it('preserves Slovak organization and unit numbers including the historical six-digit spelling', function (): void {
    // Synthetic probes of the REPLIK IČO field, labour ministry zero-padding,
    // the NBS and Ministry print groupings, and the Ministry's 12-digit unit field.
    foreach ([
        ['135791', '00135791'],
        ['000001', '00000001'],
        ['00135791', '00135791'],
        ['00 135 791', '00135791'],
        ["00\u{a0}135\u{a0}791", '00135791'],
        ['00 13 57 91', '00135791'],
        ['001357910023', '001357910023'],
        ['000000000000', '000000000000'],
    ] as [$spelling, $raw]) {
        $number = Outcome::of(fn () => Ico::parse($spelling));
        expect($number)->toBeInstanceOf(Ico::class);
        expect(Outcome::of(fn () => $number->compact()))->toBe($raw)->and($number->value())->toBe($raw)
            ->and(Ico::check($spelling))->toBeNull()->and(Ico::isValid($spelling))->toBeTrue();
    }
    // A data-quality check on the ordinary field does not establish a rejection
    // across all issues. Preserve every terminal digit in the structural profile.
    foreach (range(0, 9) as $last) {
        expect(Ico::check('0013579'.$last))->toBeNull()
            ->and(Ico::check('00135791002'.$last))->toBeNull();
    }
    expect(Ico::corroboration())->toBe([])->and(method_exists(Ico::class, 'fake'))->toBeTrue();
});

it('distinguishes malformed spellings and widths in the Slovak register field', function (): void {
    foreach (['', 'SK00135791', '00135A91', '１２３４５６７８', '00135791/0023', '00-135-791',
        '135 791', '0 013 5791', '001 35 791', '00135791 0023', ' 00135791', "00135791\n",
        "00\t135\t791", "\0000135791", '00 13  57 91', "00\xff135791"] as $value) {
        expect(Ico::check($value))->toBe(GenericInvalidReason::InvalidFormat)
            ->and(Ico::tryParse($value))->toBeNull();
    }
    foreach ([1, 5, 7, 9, 10, 11, 13, 128] as $width) {
        expect(Ico::check(str_repeat('0', $width)))->toBe(GenericInvalidReason::InvalidLength);
    }
    expect(Ico::check(str_repeat('0', 129)))->toBe(InputRejection::TooLarge);
});

it('protects both company and natural-person entrepreneur IČOs', function (): void {
    expect(Outcome::of(fn () => Disclosure::verify(Ico::class, '00135791', '135791', '00135A91', GenericInvalidReason::InvalidFormat)))->toBeNull();
    expect(Outcome::of(fn () => Disclosure::verify(Ico::class, '001357910023', '001357910023', '00135791/0023', GenericInvalidReason::InvalidFormat)))->toBeNull();
    $number = Ico::parse('001357910023');
    expect(array_values((array) $number))->toHaveCount(1)
        ->and(array_values((array) $number)[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
