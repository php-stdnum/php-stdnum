<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Detectable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\MT\IdentityCard;
use Stdnum\MT\IdentityCardFormat;
use Stdnum\MT\InvalidIdentityCardException;
use Stdnum\Registry\Registry;
use Stdnum\Registry\UnsupportedIdentifiers;
use Stdnum\Tests\MT\IdentityCard\TestVectors;

it('validates identity card synthetics — one per allowed letter', function (string $id): void {
    expect(IdentityCard::isValid($id))->toBeTrue()
        ->and(IdentityCard::check($id))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes the short form, letter case and whitespace', function (string $input, string $canonical): void {
    $id = IdentityCard::parse($input);

    expect($id->value())->toBe($canonical)
        ->and($id->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a letter outside the allowed set as InvalidComponent', function (string $id): void {
    expect(IdentityCard::check($id))->toBe(GenericInvalidReason::InvalidComponent);
})->with(TestVectors::INVALID_COMPONENT);

it('rejects a digit count outside 3–7 as InvalidLength', function (string $id): void {
    expect(IdentityCard::check($id))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a wrong shape as InvalidFormat', function (string $id): void {
    expect(IdentityCard::check($id))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('implements the core contracts and exposes value/compact', function (): void {
    $id = new IdentityCard('1234567M');

    expect($id)->toBeInstanceOf(Validator::class)
        ->and($id)->toBeInstanceOf(Formattable::class)
        ->and($id)->toBeInstanceOf(Detectable::class)
        ->and($id->value())->toBe('1234567M')
        ->and($id->compact())->toBe('1234567M')
        ->and((string) $id)->toBe('1234567M')
        ->and($id->jsonSerialize())->toBe('1234567M');
});

it('corroborates nothing — a format-only number (empty surface)', function (): void {
    expect(IdentityCard::corroboration())->toBe([]);
});

it('formats raw / masked', function (): void {
    $id = new IdentityCard('1234567M');

    expect($id->format())->toBe('1234567M')
        ->and($id->format(IdentityCardFormat::Raw))->toBe('1234567M')
        ->and($id->format(IdentityCardFormat::Masked))->toBe('*******M');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => IdentityCard::parse('1234567X'))->toThrow(InvalidIdentityCardException::class);
    expect(IdentityCard::tryParse('1234567X'))->toBeNull();

    $reason = null;
    try {
        IdentityCard::parse('1234567X');
    } catch (InvalidIdentityCardException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidComponent);
});

it('is registered as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    $person = array_column(Registry::byKind(Kind::Person), 'class');
    $tax = array_column(Registry::byKind(Kind::Tax), 'class');

    expect($person)->toContain(IdentityCard::class)
        ->and($tax)->toContain(IdentityCard::class);
});

it('is distinct from the MT VAT number', function (): void {
    Registry::flush();

    $mt = array_column(Registry::byIso(Iso::MT), 'class');

    expect($mt)->toContain(IdentityCard::class)
        ->and($mt)->toContain(Stdnum\MT\Vat::class);
});

it('refuses a nine-digit TIN as an ordinary wrong-length value, as only its length is published', function (string $tin): void {
    // Malta issues non-nationals and entities a separate nine-digit TIN (row mt-tin9,
    // docs/reference/mt.md#mt-identity-card-provenance). The MTCA and the OECD sheet give its length and nothing else, so the
    // class is declared without a matcher, and the card's own length rule answers.
    expect(IdentityCard::check($tin))->toBe(GenericInvalidReason::InvalidLength)
        ->and(UnsupportedIdentifiers::classify(IdentityCard::class, $tin))->toBeNull();
})->with([
    'synthetic nine digits' => ['123456789'],
    // FS-TIN's secondary prefix rule (11, 22, ... 88) does not change the answer.
    'synthetic, FS-TIN prefix 11' => ['112345678'],
]);
