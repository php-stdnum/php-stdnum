<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Algorithm\Weighted;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\GR\InvalidVatException;
use Stdnum\GR\Vat;
use Stdnum\GR\VatFormat;
use Stdnum\Tests\GR\Vat\TestVectors;

it('validates the published anchor and the algorithm synthetics', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes separators, the EL/GR prefix and the legacy eight-digit form', function (string $input, string $canonical): void {
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a non-digit input as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a wrong length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a bad mod-11 check as InvalidChecksum', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('derives the check digit as (powers-of-two weighted sum) mod 11 mod 10', function (): void {
    // Weights 2^8..2^1 over the first eight digits; 060000009 -> check digit 9.
    expect(Weighted::sum('060000009', [256, 128, 64, 32, 16, 8, 4, 2]) % 11 % 10)->toBe(9)
        ->and(Vat::isValid('060000009'))->toBeTrue();
});

it('implements the core contracts and exposes value/compact', function (): void {
    $vat = new Vat('060000009');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('060000009')
        ->and($vat->compact())->toBe('060000009')
        ->and((string) $vat)->toBe('060000009')
        ->and($vat->jsonSerialize())->toBe('060000009');
});

it('preserves the national number under the EL prefix', function (): void {
    $vat = new Vat('060000009');
    $eu = Stdnum\EU\Vat::fromNational($vat);

    expect($eu->prefix)->toBe('EL')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('060000009');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('123456783');

    expect($vat->format())->toBe('123456783')
        ->and($vat->format(VatFormat::Raw))->toBe('123456783')
        ->and($vat->format(VatFormat::Masked))->toBe('******783')
        ->and($vat->format(VatFormat::Separated))->toBe('123 456 783');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('123456781'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('123456781'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('123456781');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('rejects the Greek ISO prefix on the national-only VAT entry point', function (): void {
    expect(fn () => Vat::fromNationalNumber('GR123456783'))->toThrow(InvalidVatException::class);
});
