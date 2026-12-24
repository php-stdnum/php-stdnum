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
use Stdnum\PL\InvalidVatException;
use Stdnum\PL\Vat;
use Stdnum\PL\VatFormat;
use Stdnum\Tests\PL\Vat\TestVectors;

it('validates the published and synthetic anchors', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()
        ->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes separators and a leading PL prefix to the canonical value', function (string $input, string $canonical): void {
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)
        ->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects non-digit input as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects wrong length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a bad check digit as InvalidChecksum (incl. the remainder-10 case)', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('implements the core contracts and exposes value/compact/check-digit', function (): void {
    $vat = new Vat('2234567895');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('2234567895')
        ->and($vat->compact())->toBe('2234567895')
        ->and($vat->checkDigit)->toBe(5)
        ->and((string) $vat)->toBe('2234567895')
        ->and($vat->jsonSerialize())->toBe('2234567895');
});

it('derives the check digit through the shared Weighted primitive', function (): void {
    // The check digit is the weighted mod-11 sum of the first nine digits.
    $sum = Weighted::sum('2234567895', [6, 5, 7, 2, 3, 4, 5, 6, 7]);

    expect($sum % 11)->toBe(5)
        ->and((new Vat('2234567895'))->checkDigit)->toBe(5);
});

it('preserves the national number under the PL prefix', function (): void {
    $vat = new Vat('2234567895');
    $eu = Stdnum\EU\Vat::fromNational($vat);

    expect($eu->prefix)->toBe('PL')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('2234567895');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('2234567895');

    expect($vat->format())->toBe('2234567895')
        ->and($vat->format(VatFormat::Raw))->toBe('2234567895')
        ->and($vat->format(VatFormat::Masked))->toBe('********95')
        ->and($vat->format(VatFormat::Separated))->toBe('223-456-78-95');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('2234567894'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('2234567894'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('2234567894');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('reaches the first and last NIP body completions with the seeded ninth draw', function (): void {
    // Mulberry32 gives the eight-digit prefixes. In ascending final-digit order
    // the ninth draw chooses 9 for seed 5 and 0 for seed 10. PL VAT (NIP) gives
    // the weighted controls 8 and 6 respectively.
    expect(Vat::fake(seed: 5)->value())->toBe('6726057498')
        ->and(Vat::fake(seed: 10)->value())->toBe('5968442006');
});
