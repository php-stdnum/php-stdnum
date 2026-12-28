<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Algorithm\Luhn;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\SE\InvalidVatException;
use Stdnum\SE\Vat;
use Stdnum\SE\VatFormat;
use Stdnum\Tests\SE\Vat\TestVectors;

it('validates the published anchor and the algorithm synthetics', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes separators, whitespace and the SE prefix', function (string $input, string $canonical): void {
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a wrong group suffix, a non-digit or empty as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a wrong length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a bad Luhn check as InvalidChecksum', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('checks Luhn over the 10-digit organisationsnummer, not the group suffix', function (): void {
    // The check runs on the first ten digits; the trailing 01 is the fixed group.
    expect(Luhn::isValid('1234567897'))->toBeTrue()
        ->and(Vat::isValid('222222222201'))->toBeTrue()
        // Same org number, wrong group suffix -> rejected on structure, not checksum.
        ->and(Vat::check('123456789799'))->toBe(GenericInvalidReason::InvalidFormat);
});

it('implements the core contracts and exposes value/compact', function (): void {
    $vat = new Vat('222222222201');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('222222222201')
        ->and($vat->compact())->toBe('222222222201')
        ->and((string) $vat)->toBe('222222222201')
        ->and($vat->jsonSerialize())->toBe('222222222201');
});

it('preserves the national number under the SE prefix', function (): void {
    $vat = new Vat('222222222201');
    $eu = Stdnum\EU\Vat::fromNational($vat);

    expect($eu->prefix)->toBe('SE')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('222222222201');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('222222222201');

    expect($vat->format())->toBe('222222222201')
        ->and($vat->format(VatFormat::Raw))->toBe('222222222201')
        ->and($vat->format(VatFormat::Masked))->toBe('************')
        ->and($vat->format(VatFormat::Separated))->toBe('222222-2222 01');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('123456789101'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('123456789101'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('123456789101');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('reports the organisation-number checksum as its detection evidence', function (): void {
    expect(\Stdnum\SE\Vat::corroboration())->toBe([\Stdnum\Contract\Corroboration::Checksum]);
});
