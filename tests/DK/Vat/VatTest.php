<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Algorithm\Weighted;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\DK\InvalidVatException;
use Stdnum\DK\Vat;
use Stdnum\DK\VatFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\DK\Vat\TestVectors;

it('validates the published anchor and the algorithm synthetics', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes separators, whitespace and the DK prefix', function (string $input, string $canonical): void {
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a non-digit input as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('is permissive on a leading-zero number that passes the check (deferred to VIES)', function (string $vat): void {
    // DK VAT (CVR): the primary source states no non-zero-leading rule; python-stdnum's
    // leading-zero format guard is unsourced, so we accept and defer to VIES.
    expect(Vat::isValid($vat))->toBeTrue();
})->with(TestVectors::VALID_LEADING_ZERO);

it('rejects a wrong length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a bad mod-11 check as InvalidChecksum', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('validates via the weighted mod-11 sum over all eight digits', function (): void {
    // Weights 2,7,6,5,4,3,2,1 across all digits; valid iff the sum is 0 mod 11.
    expect(Weighted::sum('31000009', [2, 7, 6, 5, 4, 3, 2, 1]) % 11)->toBe(0)
        ->and(Vat::isValid('31000009'))->toBeTrue();
});

it('implements the core contracts and exposes value/compact', function (): void {
    $vat = new Vat('31000009');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('31000009')
        ->and($vat->compact())->toBe('31000009')
        ->and((string) $vat)->toBe('31000009')
        ->and($vat->jsonSerialize())->toBe('31000009');
});

it('preserves the national number under the DK prefix', function (): void {
    $vat = new Vat('31000009');
    $eu = Stdnum\EU\Vat::fromNational($vat);

    expect($eu->prefix)->toBe('DK')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('31000009');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('31000009');

    expect($vat->format())->toBe('31000009')
        ->and($vat->format(VatFormat::Raw))->toBe('31000009')
        ->and($vat->format(VatFormat::Masked))->toBe('******09')
        ->and($vat->format(VatFormat::Separated))->toBe('31 00 00 09');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('93479477'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('93479477'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('93479477');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

/*
 * Skatteforvaltningen, Den juridiske vejledning 2026-2,
 * A.B.1.2.8.6.6.2.3.3.3: for a Danish entity the tax registration number is the
 * CVR or SE number, and the VAT number equals that number. A tax scope must find
 * the type (DK VAT (CVR), Registry and detection).
 */
it('is found under a tax scope', function (): void {
    $found = array_values(array_filter(
        Stdnum\Stdnum::detect('31000009', Stdnum\Detection\Scope::kind(Stdnum\Kind::Tax))->all(),
        static fn (Stdnum\Detection\Candidate $c): bool => $c->id === Vat::class,
    ));

    expect($found)->toHaveCount(1)
        ->and($found[0]->hasKind(Stdnum\Kind::Tax))->toBeTrue();
});

it('keeps the internal pairs of a Danish CVR in their original positions', function (): void {
    expect(Vat::parse('61733094')->format(VatFormat::Separated))->toBe('61 73 30 94');
});
