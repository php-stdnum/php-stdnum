<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Algorithm\Iso7064Mod11_10;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\HR\InvalidVatException;
use Stdnum\HR\Vat;
use Stdnum\HR\VatFormat;
use Stdnum\Tests\HR\Vat\TestVectors;

it('validates the published anchor and the algorithm synthetics', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes separators, whitespace and the HR prefix', function (string $input, string $canonical): void {
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a non-digit input as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a wrong length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a bad ISO 7064 Mod 11,10 check as InvalidChecksum', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('validates via the shared ISO 7064 Mod 11,10 primitive over all eleven digits', function (): void {
    expect(Iso7064Mod11_10::isValid('70000000004'))->toBeTrue()
        ->and(Vat::isValid('70000000004'))->toBeTrue();
});

it('implements the core contracts and exposes value/compact', function (): void {
    $vat = new Vat('70000000004');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('70000000004')
        ->and($vat->compact())->toBe('70000000004')
        ->and((string) $vat)->toBe('70000000004')
        ->and($vat->jsonSerialize())->toBe('70000000004');
});

it('preserves the national number under the HR prefix', function (): void {
    $vat = new Vat('70000000004');
    $eu = Stdnum\EU\Vat::fromNational($vat);

    expect($eu->prefix)->toBe('HR')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('70000000004');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('70000000004');

    expect($vat->format())->toBe('70000000004')
        ->and($vat->format(VatFormat::Raw))->toBe('70000000004')
        ->and($vat->format(VatFormat::Masked))->toBe('**********4')
        ->and($vat->format(VatFormat::Separated))->toBe('HR70000000004');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('40756293286'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('40756293286'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('40756293286');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});
