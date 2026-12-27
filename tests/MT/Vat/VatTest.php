<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Formattable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\MT\InvalidVatException;
use Stdnum\MT\Vat;
use Stdnum\MT\VatFormat;
use Stdnum\Tests\MT\Vat\TestVectors;

it('validates the anchor and synthetics', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes separators, whitespace and the MT prefix', function (string $input, string $canonical): void {
    expect(Vat::tryParse($input)?->compact())->toBe($canonical);
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('preserves congruent parser endings and generates the least ending for a zero body', function (): void {
    foreach (['00000000', '00000037', '00000074'] as $value) {
        expect(Vat::tryParse($value)?->compact())->toBe($value);
    }
    $generate = fn () => Vat::fake(seed: -0x6D2B79F5);
    expect($generate)->not->toThrow(InvalidVatException::class);
    expect($generate()->compact())->toBe('00000000');
});

it('accepts the bare national VAT field for EU delegation and keeps typed refusals', function (): void {
    $parse = fn () => Vat::fromNationalNumber('1234-5671');
    expect($parse)->not->toThrow(InvalidVatException::class);
    expect($parse()->compact())->toBe('12345671');

    foreach (['MT12345671' => GenericInvalidReason::InvalidFormat, str_repeat('X', 129) => InputRejection::TooLarge] as $input => $expected) {
        $reason = null;
        try {
            Vat::fromNationalNumber($input);
        } catch (InvalidVatException $exception) {
            $reason = $exception->reason;
        }
        expect($reason)->toBe($expected);
    }
});

it('rejects a non-digit input as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a wrong length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a wrong check digit as InvalidChecksum', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('imposes no leading-zero rule (a checksum-valid 0-prefixed number validates)', function (): void {
    // MT VAT: python-stdnum rejects a leading zero via an unsourced rule the
    // oracles split on; we accept — the one documented divergence.
    expect(Vat::isValid(TestVectors::PERMISSIVE_LEADING_ZERO))->toBeTrue()
        ->and(Vat::check(TestVectors::PERMISSIVE_LEADING_ZERO))->toBeNull();
});

it('implements the core contracts and exposes value/compact', function (): void {
    $vat = new Vat('12345671');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('12345671')
        ->and($vat->compact())->toBe('12345671')
        ->and((string) $vat)->toBe('12345671')
        ->and($vat->jsonSerialize())->toBe('12345671');
});

it('preserves the national number under the MT prefix', function (): void {
    $vat = new Vat('12345671');
    $eu = Stdnum\EU\Vat::fromNational($vat);

    expect($eu->prefix)->toBe('MT')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('12345671');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('12345671');

    expect($vat->format())->toBe('12345671')
        ->and($vat->format(VatFormat::Raw))->toBe('12345671')
        ->and($vat->format(VatFormat::Masked))->toBe('******71')
        ->and($vat->format(VatFormat::Separated))->toBe('MT12345671');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('14285252'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('14285252'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('14285252');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});
