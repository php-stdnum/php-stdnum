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
use Stdnum\SI\InvalidVatException;
use Stdnum\SI\Vat;
use Stdnum\SI\VatFormat;
use Stdnum\Tests\SI\Vat\TestVectors;

it('validates the published anchor and the algorithm synthetics', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes separators, whitespace and the SI prefix', function (string $input, string $canonical): void {
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a non-digit or leading-zero input as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a wrong length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a bad weighted mod-11 check as InvalidChecksum', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('maps a weighted remainder of 1 to check digit 0 (davčna convention, not EMŠO)', function (): void {
    // Base 1000002 has Σ (8..2)·d mod 11 == 1, so the check digit is 0.
    expect(Weighted::sum('10000020', [8, 7, 6, 5, 4, 3, 2]) % 11)->toBe(1)
        ->and(Vat::isValid('10000020'))->toBeTrue();
});

it('rejects a base with a weighted remainder of 0 (never issued) for any check digit', function (string $digit): void {
    // Base 1000007 has Σ (8..2)·d mod 11 == 0, so no valid number exists for it.
    expect(Weighted::sum('1000007'.$digit, [8, 7, 6, 5, 4, 3, 2]) % 11)->toBe(0)
        ->and(Vat::check('1000007'.$digit))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(['0', '5', '9']);

it('implements the core contracts and exposes value/compact', function (): void {
    $vat = new Vat('30000009');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('30000009')
        ->and($vat->compact())->toBe('30000009')
        ->and((string) $vat)->toBe('30000009')
        ->and($vat->jsonSerialize())->toBe('30000009');
});

it('preserves the national number under the SI prefix', function (): void {
    $vat = new Vat('30000009');
    $eu = Stdnum\EU\Vat::fromNational($vat);

    expect($eu->prefix)->toBe('SI')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('30000009');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('30000009');

    expect($vat->format())->toBe('30000009')
        ->and($vat->format(VatFormat::Raw))->toBe('30000009')
        ->and($vat->format(VatFormat::Masked))->toBe('*******9')
        ->and($vat->format(VatFormat::Separated))->toBe('SI30000009');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('73554810'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('73554810'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('73554810');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});
