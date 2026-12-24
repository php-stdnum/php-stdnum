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
use Stdnum\IT\PartitaIva\Enum\PartitaIvaFormat;
use Stdnum\IT\PartitaIva\Exception\InvalidPartitaIvaException;
use Stdnum\IT\PartitaIva\PartitaIva;
use Stdnum\Tests\IT\PartitaIva\TestVectors;

it('validates the published anchors', function (string $iva): void {
    expect(PartitaIva::isValid($iva))->toBeTrue()
        ->and(PartitaIva::check($iva))->toBeNull();
})->with(TestVectors::PUBLISHED);

it('accepts any structurally-valid office code (no under-sourced range check)', function (string $iva): void {
    // IT Partita IVA: we validate 11 digits + Luhn only. These are Luhn-valid numbers
    // the oracle rejects on its office-code range; we deliberately accept them.
    expect(PartitaIva::isValid($iva))->toBeTrue();
})->with(array_column(TestVectors::VALID_DIVERGES_FROM_ORACLE, 0));

it('normalizes separators and a leading IT prefix to the canonical value', function (string $input, string $canonical): void {
    $iva = PartitaIva::parse($input);

    expect($iva->value())->toBe($canonical)
        ->and($iva->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects wrong length as InvalidLength', function (string $iva): void {
    expect(PartitaIva::check($iva))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects non-digit input as InvalidFormat', function (string $iva): void {
    expect(PartitaIva::check($iva))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a bad Luhn check digit as InvalidChecksum', function (string $iva): void {
    expect(PartitaIva::check($iva))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('implements the core contracts and exposes value/compact/check-digit', function (): void {
    $iva = new PartitaIva('70000000011');

    expect($iva)->toBeInstanceOf(Validator::class)
        ->and($iva)->toBeInstanceOf(NationalVatNumber::class)
        ->and($iva)->toBeInstanceOf(Formattable::class)
        ->and($iva->value())->toBe('70000000011')
        ->and($iva->compact())->toBe('70000000011')  // identity: fixed 11 digits
        ->and($iva->checkDigit)->toBe(1)
        ->and((string) $iva)->toBe('70000000011')
        ->and($iva->jsonSerialize())->toBe('70000000011');
});

it('validates the check digit through the shared Algorithm\\Luhn primitive', function (): void {
    // The 11th digit is exactly the Luhn check digit of the first ten.
    $iva = new PartitaIva('70000000011');

    expect($iva->checkDigit)->toBe(Luhn::checkDigit('7000000001'))
        ->and(Luhn::isValid($iva->value()))->toBeTrue();
});

it('formats raw / masked / separated', function (): void {
    $iva = new PartitaIva('70000000011');

    expect($iva->format())->toBe('70000000011')
        ->and($iva->format(PartitaIvaFormat::Raw))->toBe('70000000011')
        ->and($iva->format(PartitaIvaFormat::Masked))->toBe('*******0011')
        ->and($iva->format(PartitaIvaFormat::Separated))->toBe('7000000 001 1');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => PartitaIva::parse(TestVectors::INVALID_CHECKSUM[0]))
        ->toThrow(InvalidPartitaIvaException::class);
    expect(PartitaIva::tryParse(TestVectors::INVALID_CHECKSUM[0]))->toBeNull();

    $reason = null;
    try {
        PartitaIva::parse(TestVectors::INVALID_CHECKSUM[0]);
    } catch (InvalidPartitaIvaException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('keeps the final control distinct from the final office digit', function (): void {
    $iva = PartitaIva::parse('12345670017');
    expect($iva->checkDigit)->toBe(7)
        ->and($iva->format(PartitaIvaFormat::Separated))->toBe('1234567 001 7');
});

it('preserves the national number under the IT prefix', function (): void {
    $iva = new PartitaIva('70000000011');
    $eu = Stdnum\EU\Vat::fromNational($iva);

    expect($eu->prefix)->toBe('IT')
        ->and($eu->toNational())->toEqual($iva)
        ->and($eu->toNational()->value())->toBe('70000000011');
});

it('takes only the raw string in its constructor — no injected client', function (): void {
    $params = (new ReflectionMethod(PartitaIva::class, '__construct'))->getParameters();

    expect($params)->toHaveCount(1)
        ->and($params[0]->getName())->toBe('value')
        ->and((string) $params[0]->getType())->toBe('string');
});
