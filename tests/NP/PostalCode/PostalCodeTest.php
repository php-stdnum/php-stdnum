<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\NP\InvalidPostalCodeException;
use Stdnum\NP\PostalCode;
use Stdnum\Postal\PostalFormat;

it('reads the Nepalese postal code and retains its canonical text', function (): void {
    expect(class_exists(PostalCode::class))->toBeTrue();
    foreach (['7050205', '७०५०२०५'] as $input) {
        $code = PostalCode::parse($input);
        expect($code->value())->toBe('7050205')
            ->and($code->compact())->toBe('7050205')
            ->and($code->format())->toBe('7050205')
            ->and($code->format(PostalFormat::Separated))->toBe('7050205')
            ->and($code->format(PostalFormat::Masked))->toBe('*******')
            ->and((string) $code)->toBe('7050205')
            ->and(json_decode(json_encode($code, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR))->toBe('7050205');
    }
    // Source specimens and unallocated lexical boundaries are documented in Nepalese postal code.
    foreach (['10106', '1010611', '44601', '10100', '७०५०१', '60001', '7000199', '70001', '7000101'] as $value) {
        expect(PostalCode::check($value))->toBeNull();
    }
    expect(PostalCode::parse('१२३४५')->compact())->toBe('12345')
        ->and(PostalCode::parse('६७८९०')->compact())->toBe('67890');
    expect(PostalCode::corroboration())->toBe([Corroboration::RegionTable]);
});

it('reports the Nepalese postal code rejection reasons', function (): void {
    expect(class_exists(PostalCode::class))->toBeTrue();
    $groups = [
        [GenericInvalidReason::InvalidFormat, ['70502-05', '7०५०२०५', '７０５０２０５', '', '１２３４', "7050205\n"]],
        [GenericInvalidReason::InvalidLength, ['705020', '७०५०२०', '7050', '70502050']],
        [GenericInvalidReason::InvalidComponent, ['00001', '80001', '9000199', '००००१', '1010600', '७०५०२००']],
        [InputRejection::TooLarge, [str_repeat('0', 129)]],
    ];
    foreach ($groups as [$reason, $examples]) {
        foreach ($examples as $input) {
            expect(PostalCode::check($input))->toBe($reason)
                ->and(PostalCode::isValid($input))->toBeFalse()
                ->and(PostalCode::tryParse($input))->toBeNull();
            expect(fn () => PostalCode::parse($input))->toThrow(InvalidPostalCodeException::class);
        }
    }
});

it('reproduces the Nepalese postal code generation boundaries and seeds', function (): void {
    expect(class_exists(PostalCode::class))->toBeTrue();
    foreach ([0 => '1010603', 42 => '1010607', -42 => '1010601', 7 => '1010601', 4 => '1010611'] as $seed => $expected) {
        expect(PostalCode::fake(seed: $seed)->compact())->toBe($expected)
            ->and(PostalCode::fake(seed: $seed, now: new DateTimeImmutable('@0'))->compact())->toBe($expected)
            ->and(PostalCode::fake(seed: $seed + 4294967296)->compact())->toBe($expected);
    }
});
