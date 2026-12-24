<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Algorithm\Weighted;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\FI\InvalidVatException;
use Stdnum\FI\Vat;
use Stdnum\FI\VatFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\FI\Vat\TestVectors;

it('validates the published anchor and the algorithm synthetics', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes separators, whitespace, the hyphen and the FI prefix', function (string $input, string $canonical): void {
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a non-digit input as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a wrong length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a bad mod-11 check as InvalidChecksum', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('validates via the weighted mod-11 sum over all eight digits', function (): void {
    // Weights 7,9,10,5,8,4,2,1 across all digits; valid iff the sum is 0 mod 11.
    expect(Weighted::sum('30000001', [7, 9, 10, 5, 8, 4, 2, 1]) % 11)->toBe(0)
        ->and(Vat::isValid('30000001'))->toBeTrue();
});

it('implements the core contracts and exposes value/compact', function (): void {
    $vat = new Vat('30000001');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('30000001')
        ->and($vat->compact())->toBe('30000001')
        ->and((string) $vat)->toBe('30000001')
        ->and($vat->jsonSerialize())->toBe('30000001');
});

it('preserves the national number under the FI prefix', function (): void {
    $vat = new Vat('30000001');
    $eu = Stdnum\EU\Vat::fromNational($vat);

    expect($eu->prefix)->toBe('FI')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('30000001');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('30000001');

    expect($vat->format())->toBe('30000001')
        ->and($vat->format(VatFormat::Raw))->toBe('30000001')
        ->and($vat->format(VatFormat::Masked))->toBe('******01')
        ->and($vat->format(VatFormat::Separated))->toBe('3000000-1');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('29778655'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('29778655'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('29778655');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('takes both end digits of the Finnish VAT completion list under seeded generation', function (): void {
    // The first six Mulberry32 draws fix the prefixes. The seventh draw selects
    // the first or last admissible digit. The Finnish weighted controls are 9 and 3.
    expect(Vat::fake(seed: 6)->value())->toBe('50625009')
        ->and(Vat::fake(seed: 26)->value())->toBe('57508593');
});
