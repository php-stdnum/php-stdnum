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
use Stdnum\PT\InvalidVatException;
use Stdnum\PT\Vat;
use Stdnum\PT\VatFormat;
use Stdnum\Tests\PT\Vat\TestVectors;

it('validates the published anchor and the algorithm synthetics', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes separators, whitespace and the PT prefix', function (string $input, string $canonical): void {
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a non-digit or a leading zero as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a wrong length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a bad mod-11 check as InvalidChecksum', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('derives the check digit as (11 - (weighted sum mod 11)) mod 11 mod 10', function (): void {
    // 111111110: the weighted sum of the first eight digits is 44, 44 mod 11 = 0,
    // (11 - 0) mod 11 mod 10 = 0 -> the trailing check digit (the remainder-0 seam).
    expect(Weighted::sum('11111111', [9, 8, 7, 6, 5, 4, 3, 2]))->toBe(44)
        ->and((11 - 44 % 11) % 11 % 10)->toBe(0)
        ->and(Vat::isValid('111111110'))->toBeTrue();
});

it('implements the core contracts and exposes value/compact', function (): void {
    $vat = new Vat('111111110');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('111111110')
        ->and($vat->compact())->toBe('111111110')
        ->and((string) $vat)->toBe('111111110')
        ->and($vat->jsonSerialize())->toBe('111111110');
});

it('preserves the national number under the PT prefix', function (): void {
    $vat = new Vat('111111110');
    $eu = Stdnum\EU\Vat::fromNational($vat);

    expect($eu->prefix)->toBe('PT')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('111111110');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('111111110');

    expect($vat->format())->toBe('111111110')
        ->and($vat->format(VatFormat::Raw))->toBe('111111110')
        ->and($vat->format(VatFormat::Masked))->toBe('*********')
        ->and($vat->format(VatFormat::Separated))->toBe('111 111 110');

    // Distinct digits, so a shifted mask window or group boundary cannot pass unseen.
    $distinct = new Vat('123456789');

    expect($distinct->format(VatFormat::Masked))->toBe('*********')
        ->and($distinct->format(VatFormat::Separated))->toBe('123 456 789');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('527820050'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('527820050'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('527820050');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('reports a Cartão de Cidadão document number as a declared unsupported class, not a malformed NIF', function (string $document): void {
    // AMA, Validação de Número de Documento do Cartão de Cidadão v1.0: DDDDDDDD C AA T,
    // with a check over all twelve characters (letters A=10..Z=35, every second
    // element from the right doubled) (row pt-cc-document-number, PT VAT (NIF)). A letter
    // in the version meets Vat at the format rejection; an all-digit version at the
    // length rejection.
    $parseReason = null;
    try {
        Vat::parse($document);
    } catch (InvalidVatException $e) {
        $parseReason = $e->reason;
    }

    expect(Vat::check($document))->toBe(GenericInvalidReason::UnsupportedIdentifierClass)
        ->and($parseReason)->toBe(GenericInvalidReason::UnsupportedIdentifierClass)
        ->and(Vat::isValid($document))->toBeFalse();
})->with([
    'the AMA specimen' => ['000000000ZZ4'],
    'the AMA specimen as written' => ['00000000 0 ZZ4'],
    'lower-case version letters' => ['000000000zz4'],
    'synthetic, letters in the version' => ['395131118YS5'],
    'synthetic, an all-digit version' => ['701862489104'],
]);

it('keeps the ordinary reason for a value that is not a well-formed document number', function (string $value, GenericInvalidReason $reason): void {
    expect(Vat::check($value))->toBe($reason);
})->with([
    'the AMA specimen with its check digit off by one' => ['000000000ZZ5', GenericInvalidReason::InvalidFormat],
    'all-digit, wrong check digit' => ['701862489105', GenericInvalidReason::InvalidLength],
    'a letter in the civil number' => ['0000000A0ZZ4', GenericInvalidReason::InvalidFormat],
    'eleven characters' => ['00000000ZZ4', GenericInvalidReason::InvalidFormat],
    'thirteen characters' => ['0000000000ZZ4', GenericInvalidReason::InvalidFormat],
]);

it('keeps a leading four in the natural-person NIF range with a zero second digit', function (): void {
    $number = Vat::parse('400000008');
    expect($number->isNaturalPerson)->toBeTrue()
        ->and($number->kinds())->toContain(\Stdnum\Kind::Person);
});
