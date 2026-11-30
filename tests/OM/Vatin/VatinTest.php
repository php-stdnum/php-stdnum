<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\GenericInvalidReason as Reason;
use Stdnum\InputRejection;
use Stdnum\OM\Vatin;
use Stdnum\Tests\CompanyTaxIdentifiers\Disclosure;
use Stdnum\Tests\CompanyTaxIdentifiers\Outcome;

it('accepts the national numeric and terminal-X VATIN representations', function (): void {
    // Synthetic bodies drawn from the spellings in OTA's Fawtara rollout and eDEC 0248.
    $synthetic = 'OM012345678X';
    expect(class_exists(Vatin::class) ? Outcome::of(fn () => Vatin::tryParse($synthetic)?->compact()) : null)->toBe($synthetic);
    foreach (['OM012345678X', 'om012345678x', 'Om012345678X', 'oM012345678x'] as $spelling) {
        expect(Vatin::check($spelling))->toBeNull()
            ->and(Outcome::of(fn () => Vatin::parse($spelling)->value()))->toBe($synthetic);
    }
    foreach (str_split('0123456789X') as $terminal) {
        $value = 'OM000000000'.$terminal;
        expect(Vatin::isValid($value))->toBeTrue()
            ->and(Outcome::of(fn () => Vatin::tryParse($value)?->compact()))->toBe($value);
    }
    expect(Vatin::corroboration())->toBe([])
        ->and(is_subclass_of(Vatin::class, Fakeable::class))->toBeTrue()
        ->and(method_exists(Vatin::class, 'fake'))->toBeTrue();
});

it('preserves the VATIN prefix and bounds its alphabet and width', function (): void {
    expect(class_exists(Vatin::class))->toBeTrue();
    foreach (['', 'OM', '0123456789', 'TAX0123456789', '0248:OM0123456789', 'OM012345678A',
        'OM01234567X9', 'OMX123456789', 'OMX12345678X', 'OM012345６789', 'OM١٢٣٤٥٦٧٨٩٠',
        ' OM012345678X', 'OM012345678X ', 'OM 012345678X', 'OM012-345678X', 'OM012.345678X',
        "OM012345678X\n", "OM012345678\0", "OM012345678\xFF"] as $bad) {
        expect(Vatin::check($bad))->toBe(Reason::InvalidFormat)
            ->and(Vatin::isValid($bad))->toBeFalse()
            ->and(Vatin::tryParse($bad))->toBeNull();
    }
    foreach (['OM0', 'OM01234567X', 'OM01234567890', 'OM'.str_repeat('0', 126)] as $shortOrLong) {
        expect(Vatin::check($shortOrLong))->toBe(Reason::InvalidLength);
    }
    expect(Vatin::check('OM'.str_repeat('0', 127)))->toBe(InputRejection::TooLarge);
});

it('redacts VAT registrations across implicit disclosure and storage boundaries', function (): void {
    expect(class_exists(Vatin::class))->toBeTrue();
    expect(Outcome::of(fn () => Disclosure::verify(Vatin::class, 'OM012345678X', 'om012345678x', 'OM012345678A', Reason::InvalidFormat)))->toBeNull();
    $properties = array_values((array) Vatin::parse('om012345678x'));
    expect($properties)->toHaveCount(1)->and($properties[0])->toBeInstanceOf(SensitiveParameterValue::class);
});
