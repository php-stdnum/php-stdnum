<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Formattable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\LU\InvalidVatException;
use Stdnum\LU\Vat;
use Stdnum\LU\VatFormat;
use Stdnum\Tests\LU\Vat\TestVectors;

it('validates the anchor and synthetics', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes separators, whitespace and the LU prefix', function (string $input, string $canonical): void {
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a non-digit input as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a wrong length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects wrong check digits as InvalidChecksum', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('implements the core contracts and exposes value/compact', function (): void {
    $vat = new Vat('70000015');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('70000015')
        ->and($vat->compact())->toBe('70000015')
        ->and((string) $vat)->toBe('70000015')
        ->and($vat->jsonSerialize())->toBe('70000015');
});

it('preserves the national number under the LU prefix', function (): void {
    $vat = new Vat('70000015');
    $eu = Stdnum\EU\Vat::fromNational($vat);

    expect($eu->prefix)->toBe('LU')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('70000015');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('70000015');

    expect($vat->format())->toBe('70000015')
        ->and($vat->format(VatFormat::Raw))->toBe('70000015')
        ->and($vat->format(VatFormat::Masked))->toBe('******15')
        ->and($vat->format(VatFormat::Separated))->toBe('LU70000015');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('30240291'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('30240291'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('30240291');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});
