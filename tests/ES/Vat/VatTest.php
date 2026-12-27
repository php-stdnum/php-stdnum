<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Formattable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\ES\InvalidVatException;
use Stdnum\ES\Vat;
use Stdnum\ES\VatFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\ES\Vat\TestVectors;

it('validates DNI numbers (leading digit)', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID_DNI);

it('validates NIE numbers (X/Y/Z)', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID_NIE);

it('validates special personal NIFs (K/L/M)', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID_KLM);

it('validates CIF numbers (org letter)', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID_CIF);

it('accepts either the digit or the letter control for a CIF', function (): void {
    [$digitForm, $letterForm] = TestVectors::CIF_EITHER_CONTROL;

    expect(Vat::isValid($digitForm))->toBeTrue()
        ->and(Vat::isValid($letterForm))->toBeTrue()
        // ...but not an arbitrary other letter for the same body.
        ->and(Vat::isValid(substr($digitForm, 0, 8).'F'))->toBeFalse();
});

it('normalizes separators, whitespace, case and a leading ES prefix', function (string $input, string $canonical): void {
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)
        ->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects an invalid leading char / middle non-digit as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a wrong length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a wrong control character as InvalidChecksum', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('implements the core contracts and exposes value/compact', function (): void {
    $vat = new Vat('B60637865');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('B60637865')
        ->and($vat->compact())->toBe('B60637865')
        ->and((string) $vat)->toBe('B60637865')
        ->and($vat->jsonSerialize())->toBe('B60637865');
});

it('preserves the national number under the ES prefix', function (): void {
    $vat = new Vat('B60637865');
    $eu = Stdnum\EU\Vat::fromNational($vat);

    expect($eu->prefix)->toBe('ES')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('B60637865');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('12345678Z');

    expect($vat->format())->toBe('12345678Z')
        ->and($vat->format(VatFormat::Raw))->toBe('12345678Z')
        ->and($vat->format(VatFormat::Masked))->toBe('*********')
        ->and($vat->format(VatFormat::Separated))->toBe('12345678-Z');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('53668586Z'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('53668586Z'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('53668586Z');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('classifies an out-of-alphabet NIF character before checking width', function (): void {
    expect(Vat::check('?'))->toBe(GenericInvalidReason::InvalidFormat);
});
