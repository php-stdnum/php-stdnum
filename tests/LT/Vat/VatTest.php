<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Formattable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\LT\InvalidVatException;
use Stdnum\LT\Vat;
use Stdnum\LT\VatFormat;
use Stdnum\Tests\LT\Vat\TestVectors;

it('validates the anchors and synthetics', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID);

it('validates both lengths and the two-stage checksum', function (): void {
    expect(Vat::isValid('210000011'))->toBeTrue()      // 9-digit organisation
        ->and(Vat::isValid('310000000017'))->toBeTrue()   // 12-digit temporarily registered
        ->and(Vat::isValid('410000000018'))->toBeTrue();  // 12-digit, check digit from the first stage
});

it('normalizes separators, whitespace and the LT prefix', function (string $input, string $canonical): void {
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a non-digit input as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a wrong length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a wrong check digit as InvalidChecksum', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('requires the PVM index 1 as the penultimate digit of a twelve-digit code', function (string $vat): void {
    // VMI order No. 178 as in force, point 23: LT + a ten-digit sequence + PVM index
    // "1" + check digit; VMI i.MAS-MMIS v5.0 error 32005 states it as a validation
    // rule for the twelve-digit PVM code.
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidComponent)
        ->and(Vat::isValid($vat))->toBeFalse();
})->with(TestVectors::TWELVE_DIGIT_NOT_INDEX_ONE);

it('requires the penultimate digit to be the PVM index 1', function (string $vat): void {
    // At both lengths. Twelve digits: VMI order No. 178 as in force, point 23. Nine
    // digits: the same order's sentence composing the code of a legal person
    // registered before 2004-03-14 with "PVM indekso „1“", in force from 2004-03-15
    // to 2014-06-29 and the source for every code of that form (VAT number (PVM mokėtojo kodas)).
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidComponent)
        ->and(Vat::isValid($vat))->toBeFalse();
})->with(TestVectors::NOT_PVM_INDEX_ONE);

it('applies the second checksum stage at both lengths (first pass 10)', function (string $vat): void {
    // The nine-digit form was briefly excluded from the second stage on the
    // strength of the OECD sheet's *legal-entity code* section. `582324414` is a
    // live VAT registration of exactly this shape (see the reality corpus), so
    // the exclusion rejected real holders.
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::SECOND_STAGE);

it('implements the core contracts and exposes value/compact', function (): void {
    $vat = new Vat('210000011');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('210000011')
        ->and($vat->compact())->toBe('210000011')
        ->and((string) $vat)->toBe('210000011')
        ->and($vat->jsonSerialize())->toBe('210000011');
});

it('preserves the national number under the LT prefix', function (): void {
    $vat = new Vat('210000011');
    $eu = Stdnum\EU\Vat::fromNational($vat);

    expect($eu->prefix)->toBe('LT')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('210000011');
});

it('formats raw / masked / separated for both lengths', function (): void {
    $nine = new Vat('210000011');
    $twelve = new Vat('310000000017');

    expect($nine->format())->toBe('210000011')
        ->and($nine->format(VatFormat::Masked))->toBe('********1')
        ->and($nine->format(VatFormat::Separated))->toBe('LT210000011')
        ->and($twelve->format(VatFormat::Masked))->toBe('***********7')
        ->and($twelve->format(VatFormat::Separated))->toBe('LT310000000017');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('193988017'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('193988017'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('193988017');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});
