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
use Stdnum\HU\InvalidVatException;
use Stdnum\HU\Vat;
use Stdnum\HU\VatFormat;
use Stdnum\Tests\HU\Vat\TestVectors;

it('validates the published anchor and the algorithm synthetics', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes separators, whitespace and the HU prefix', function (string $input, string $canonical): void {
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a non-digit input as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a wrong length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a bad weighted mod-10 check as InvalidChecksum', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('validates via the weighted mod-10 sum over all eight digits', function (): void {
    // Weights 9,7,3,1,9,7,3,1 across all digits; valid iff the sum is 0 mod 10.
    expect(Weighted::sum('71000000', [9, 7, 3, 1, 9, 7, 3, 1]) % 10)->toBe(0)
        ->and(Vat::isValid('71000000'))->toBeTrue();
});

it('accepts a leading-zero number (no non-zero first-digit rule; HU VAT)', function (): void {
    expect(Vat::isValid('00000000'))->toBeTrue();
});

it('implements the core contracts and exposes value/compact', function (): void {
    $vat = new Vat('71000000');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('71000000')
        ->and($vat->compact())->toBe('71000000')
        ->and((string) $vat)->toBe('71000000')
        ->and($vat->jsonSerialize())->toBe('71000000');
});

it('preserves the national number under the HU prefix', function (): void {
    $vat = new Vat('71000000');
    $eu = Stdnum\EU\Vat::fromNational($vat);

    expect($eu->prefix)->toBe('HU')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('71000000');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('71000000');

    expect($vat->format())->toBe('71000000')
        ->and($vat->format(VatFormat::Raw))->toBe('71000000')
        ->and($vat->format(VatFormat::Masked))->toBe('*******0')
        ->and($vat->format(VatFormat::Separated))->toBe('HU71000000');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('89726387'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('89726387'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('89726387');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

/*
 * 2017. évi CL. törvény az adózás rendjéről, 7. § 2.: for that Act and the
 * tax laws, the adóazonosító szám (tax identification number) includes the közösségi
 * adószám. A tax scope must find the type (HU VAT, Registry and detection).
 */
it('is found under a tax scope', function (): void {
    $found = array_values(array_filter(
        Stdnum\Stdnum::detect('71000000', Stdnum\Detection\Scope::kind(Stdnum\Kind::Tax))->all(),
        static fn (Stdnum\Detection\Candidate $c): bool => $c->id === Vat::class,
    ));

    expect($found)->toHaveCount(1)
        ->and($found[0]->hasKind(Stdnum\Kind::Tax))->toBeTrue();
});
