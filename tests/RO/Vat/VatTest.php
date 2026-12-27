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
use Stdnum\RO\InvalidVatException;
use Stdnum\RO\Vat;
use Stdnum\RO\VatFormat;
use Stdnum\Tests\RO\Vat\TestVectors;

it('validates company numbers (CIF/CUI) across lengths 2-10', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID_CUI);

it('rejects a 13-digit CNP: a personal id is not a VAT number', function (): void {
    // Deliberate divergence from python-stdnum ro/cf, which conflates the two.
    expect(Vat::isValid('1630615127181'))->toBeFalse()
        ->and(Vat::check('1630615127181'))->toBe(GenericInvalidReason::InvalidLength);
});

it('normalizes separators, whitespace, case and a leading RO prefix', function (string $input, string $canonical): void {
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a non-digit, in-range leading-zero, or empty value as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects an out-of-range digit length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a wrong check digit as InvalidChecksum', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('derives the check digit via the shared Weighted primitive', function (): void {
    // (10 * weighted sum) mod 11 mod 10 over the number left-padded to 9 digits.
    $sum = Weighted::sum('001111111', [7, 5, 3, 2, 1, 7, 5, 3, 2]);

    expect(10 * $sum % 11 % 10)->toBe(0)
        ->and((new Vat('11111110'))->value())->toBe('11111110');
});

it('implements the core contracts and exposes value/compact', function (): void {
    $vat = new Vat('11111110');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('11111110')
        ->and($vat->compact())->toBe('11111110')
        ->and((string) $vat)->toBe('11111110')
        ->and($vat->jsonSerialize())->toBe('11111110');
});

it('preserves the national number under the RO prefix', function (): void {
    $vat = new Vat('11111110');
    $eu = Stdnum\EU\Vat::fromNational($vat);

    expect($eu->prefix)->toBe('RO')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('11111110');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('11111110');

    expect($vat->format())->toBe('11111110')
        ->and($vat->format(VatFormat::Raw))->toBe('11111110')
        ->and($vat->format(VatFormat::Masked))->toBe('******10')
        ->and($vat->format(VatFormat::Separated))->toBe('RO 11111110');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('11111111'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('11111111'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('11111111');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});
