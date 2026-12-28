<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Formattable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\CY\InvalidVatException;
use Stdnum\CY\Vat;
use Stdnum\CY\VatFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Kind;
use Stdnum\Tests\CY\Vat\TestVectors;

it('validates the anchor and synthetics', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes separators, whitespace, case and the CY prefix', function (string $input, string $canonical): void {
    expect(Vat::tryParse($input)?->compact())->toBe($canonical);
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('attaches the local person possibility to the first body digit only', function (): void {
    // Each seven-zero tail contributes three to the transformed first digit.
    foreach (str_split('EDIKMQSUWY') as $first => $letter) {
        $value = $first.'0000000'.$letter;
        $vat = Vat::tryParse($value);
        $possible = in_array($first, [0, 6, 9], true);
        expect($vat?->mayBeNaturalPerson)->toBe($possible)
            ->and($vat?->kinds())->toBe($possible ? [Kind::Vat, Kind::Person] : [Kind::Vat]);
    }
});

it('accepts national text for EU delegation and distinguishes prefix and resource refusals', function (): void {
    $parse = fn () => Vat::fromNationalNumber('00-112233T');
    expect($parse)->not->toThrow(InvalidVatException::class);
    expect($parse()->compact())->toBe('00112233T');

    foreach (['CY00112233T' => GenericInvalidReason::InvalidFormat, str_repeat('X', 129) => InputRejection::TooLarge] as $input => $expected) {
        $reason = null;
        try {
            Vat::fromNationalNumber($input);
        } catch (InvalidVatException $exception) {
            $reason = $exception->reason;
        }
        expect($reason)->toBe($expected);
    }
});

it('rejects a non-digit body (empty included) as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a wrong length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a wrong check letter as InvalidChecksum', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('imposes no "cannot start with 12" rule (a correct-letter 12… number validates)', function (): void {
    // CY VAT: python-stdnum rejects a "12" start via an unsourced braemoor-lineage
    // rule; we accept — the one documented divergence.
    expect(Vat::isValid(TestVectors::PERMISSIVE_START_12))->toBeTrue()
        ->and(Vat::check(TestVectors::PERMISSIVE_START_12))->toBeNull();
});

it('accepts the post-2023 TFA (leading 6) range under the classic algorithm', function (): void {
    // Empirically confirmed (CY VAT): eight real, independently-sourced
    // post-27/3/2023 6-led Cypriot VAT numbers all satisfy the classic mod-26
    // check letter, so no separate TFA algorithm or `< 60000000` reject is
    // warranted. This locks the permissive acceptance against a future regression.
    expect(Vat::isValid(TestVectors::TFA_POST_2023))->toBeTrue()
        ->and(Vat::check(TestVectors::TFA_POST_2023))->toBeNull()
        ->and(TestVectors::TFA_POST_2023[0])->toBe('6');
});

it('implements the core contracts and exposes value/compact', function (): void {
    $vat = new Vat('00112233T');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('00112233T')
        ->and($vat->compact())->toBe('00112233T')
        ->and((string) $vat)->toBe('00112233T')
        ->and($vat->jsonSerialize())->toBe('00112233T');
});

it('preserves the national number under the CY prefix', function (): void {
    $vat = new Vat('00112233T');
    $eu = Stdnum\EU\Vat::fromNational($vat);

    expect($eu->prefix)->toBe('CY')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('00112233T');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('00112233T');

    expect($vat->format())->toBe('00112233T')
        ->and($vat->format(VatFormat::Raw))->toBe('00112233T')
        ->and($vat->format(VatFormat::Masked))->toBe('*********')
        ->and($vat->format(VatFormat::Separated))->toBe('CY00112233T');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('18260021Z'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('18260021Z'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('18260021Z');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});
