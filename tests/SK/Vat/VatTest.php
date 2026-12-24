<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Formattable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\SK\InvalidVatException;
use Stdnum\SK\Vat;
use Stdnum\SK\VatFormat;
use Stdnum\Tests\SK\Vat\TestVectors;

it('validates the authority example and ten-digit bodies', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID);

it('accepts the permissive divergences python-stdnum rejects (SK VAT, Slovak VAT syntax and control scope)', function (string $vat): void {
    // python rejects each on a rule this library does not enforce: the unsourced
    // first-/third-digit gates, or the mod-11 the authority's own example fails.
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID_DIVERGENT);

it('normalizes separators, whitespace and the SK prefix', function (string $input, string $canonical): void {
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a non-digit input as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a wrong length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects an eight- or nine-digit body: Finančná správa writes the IČ DPH as SK and ten digits', function (string $vat): void {
    // KV DPH schema 2025 (kv_dph_2025.xsd, «Identifikacne cislo platitela dane z
    // pridanej hodnoty v tuzemsku»): pattern SK\d{10}; the KV DPH page: «Pri zadávaní
    // tuzemského IČ DPH je potrebné dodržať správny formát (SK9999999999)». All 353,821
    // IČ DPH in the issuer's published registers on 2026-10-27 have ten digits.
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Vat::isValid($vat))->toBeFalse();
})->with(['12345678', '123456789', 'SK12345678', 'SK 123 456 789', '508524869']);

it('enforces no check rule at all — no digit change can flip the verdict (Slovak VAT syntax and control scope)', function (): void {
    // The tax authority specifies ten digits. No published checksum justifies rejecting any tail.
    foreach (['2004567890', '1122334455', '0000000000'] as $base) {
        for ($pos = 0, $len = strlen($base); $pos < $len; $pos++) {
            for ($d = 0; $d <= 9; $d++) {
                $mutated = substr_replace($base, (string) $d, $pos, 1);
                expect(Vat::check($mutated))->toBeNull("digit mutation {$mutated} changed the verdict");
            }
        }
    }
});

it('carries no RČ semantics: a date-shaped body is neither required nor read (Slovak VAT syntax and control scope)', function (): void {
    // The VAT format permits both date-shaped and non-date-shaped bodies.
    expect(Vat::isValid('7103194175'))->toBeTrue()        // a real RČ shape
        ->and(Vat::isValid('3001011233'))->toBeTrue()      // a FUTURE-dated RČ shape
        ->and(Vat::isValid('9999999999'))->toBeTrue()      // no RČ month/day at all
        // ...and none of them exposes a birth date: the type is not a SemanticExtractor.
        ->and(method_exists(Vat::class, 'getBirthDate'))->toBeFalse();
});

it('accepts a leading-zero body python-stdnum rejects at format (SK VAT, Slovak VAT syntax and control scope)', function (): void {
    // python-stdnum reports invalid_format here via its unsourced leading-zero
    // gate. We enforce neither that gate nor the modulus, so the value is valid.
    expect(Vat::check(TestVectors::VALID_DIVERGENT_LEADING_ZERO))->toBeNull();
});

it('masks every digit but the last', function (): void {
    expect(Vat::parse('2004567890')->format(VatFormat::Masked))->toBe('*********0')
        ->and(Vat::parse('SK0000000000')->format(VatFormat::Masked))->toBe('*********0');
});

it('implements the core contracts and exposes value/compact', function (): void {
    $vat = new Vat('1122334455');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('1122334455')
        ->and($vat->compact())->toBe('1122334455')
        ->and((string) $vat)->toBe('1122334455')
        ->and($vat->jsonSerialize())->toBe('1122334455');
});

it('preserves the national number under the SK prefix', function (): void {
    $vat = new Vat('1122334455');
    $eu = Stdnum\EU\Vat::fromNational($vat);

    expect($eu->prefix)->toBe('SK')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('1122334455');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('1122334455');

    expect($vat->format())->toBe('1122334455')
        ->and($vat->format(VatFormat::Raw))->toBe('1122334455')
        ->and($vat->format(VatFormat::Masked))->toBe('*********5')
        ->and($vat->format(VatFormat::Separated))->toBe('SK1122334455');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    // Length is the only rejecting rule left (Slovak VAT syntax and control scope), so it is what carries the
    // typed-reason contract here. `5085248698` -- the old checksum witness -- is
    // now valid and can no longer play this role.
    expect(fn () => Vat::parse('1234567'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('1234567'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('1234567');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidLength);
});
