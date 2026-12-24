<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Algorithm\Luhn;
use Stdnum\AT\InvalidVatException;
use Stdnum\AT\Vat;
use Stdnum\AT\VatFormat;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\AT\Vat\TestVectors;

it('validates the synthetic anchor, the BMF sample and the synthetics', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes separators, whitespace, case and the AT prefix', function (string $input, string $canonical): void {
    expect(Vat::check($input))->toBeNull();
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a non-U leading char, a non-digit tail or empty as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a wrong length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a bad check digit as InvalidChecksum', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('derives the check digit as (6 - Luhn residue of the 7 identifier digits) mod 10', function (): void {
    // U8593658|7: residue of the seven identifier digits is 9, (6-9) mod 10 = 7.
    expect(Luhn::checksum('8593658'))->toBe(9)
        ->and((6 - 9 + 10) % 10)->toBe(7)
        ->and(Vat::isValid('U12345675'))->toBeTrue();
});

it('implements the core contracts and exposes value/compact', function (): void {
    $vat = new Vat('U12345675');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('U12345675')
        ->and($vat->compact())->toBe('U12345675')
        ->and((string) $vat)->toBe('U12345675')
        ->and($vat->jsonSerialize())->toBe('U12345675');
});

it('preserves the national number under the AT prefix', function (): void {
    $vat = new Vat('U12345675');
    $eu = Stdnum\EU\Vat::fromNational($vat);

    expect($eu->prefix)->toBe('AT')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('U12345675');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('U12345675');

    expect($vat->format())->toBe('U12345675')
        ->and($vat->format(VatFormat::Raw))->toBe('U12345675')
        ->and($vat->format(VatFormat::Masked))->toBe('U******75')
        ->and($vat->format(VatFormat::Separated))->toBe('ATU12345675');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('U85936586'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('U85936586'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('U85936586');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});
