<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Algorithm\Iso7064Mod11_10;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\DE\InvalidVatException;
use Stdnum\DE\Vat;
use Stdnum\DE\VatFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\DE\TestVectors;

it('validates the published and synthetic anchors', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()
        ->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes separators and a leading DE prefix to the canonical value', function (string $input, string $canonical): void {
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)
        ->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('accepts a leading-zero number with a valid checksum (divergence from oracle)', function (): void {
    // The BZSt structure is "nine, digits only" — no leading-digit rule — so the
    // oracle's rejection is unsourced and we do not invent it (Vat and online verification). Existence
    // is VIES's job; offline enforces only the sourced format + checksum.
    expect(Vat::isValid(TestVectors::LEADING_ZERO_DIVERGES))->toBeTrue();
});

it('rejects non-digit input as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects wrong length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a bad check digit as InvalidChecksum', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('implements the core contracts and exposes value/compact/check-digit', function (): void {
    $vat = new Vat('135792460');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('135792460')
        ->and($vat->compact())->toBe('135792460')
        ->and($vat->checkDigit)->toBe(0)
        ->and((string) $vat)->toBe('135792460')
        ->and($vat->jsonSerialize())->toBe('135792460');
});

it('validates the check digit through the shared ISO 7064 Mod 11,10 primitive', function (): void {
    $vat = new Vat('135792460');

    expect($vat->checkDigit)->toBe(Iso7064Mod11_10::checkDigit('13579246'))
        ->and(Iso7064Mod11_10::isValid($vat->value()))->toBeTrue();
});

it('preserves the national number under the DE prefix', function (): void {
    $vat = new Vat('135792460');
    $eu = Stdnum\EU\Vat::fromNational($vat);

    expect($eu->prefix)->toBe('DE')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('135792460');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('135792460');

    expect($vat->format())->toBe('135792460')
        ->and($vat->format(VatFormat::Raw))->toBe('135792460')
        ->and($vat->format(VatFormat::Masked))->toBe('*******60')
        ->and($vat->format(VatFormat::Separated))->toBe('135 792 460');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('891132455'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('891132455'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('891132455');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('preserves the seeded German VAT payload and its ISO control', function (): void {
    expect(Vat::fake(seed: 0)->value())->toBe('302145666')
        ->and(Vat::fake(seed: 1)->value())->toBe('605992674');
});

it('exposes the nonzero ISO control as the final digit of the accepted VAT number', function (): void {
    expect(Vat::parse('DE302145666')->checkDigit)->toBe(6);
});
