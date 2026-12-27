<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\IE\InvalidVatException;
use Stdnum\IE\Vat;
use Stdnum\IE\VatFormat;
use Stdnum\Tests\IE\Vat\TestVectors;

it('validates both OECD examples and the algorithm synthetics', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID);

it('accepts an old-style +/* symbol in second position (permissive, unsourced)', function (string $vat): void {
    // IE VAT: the +/* symbols are library-corroborated but primary-unsourced, so
    // they are accepted rather than rejected (they reach the checksum stage).
    expect(Vat::isValid($vat))->toBeTrue();
})->with(TestVectors::VALID_SYMBOL_POS2);

it('normalizes separators, whitespace, case and the IE prefix', function (string $input, string $canonical): void {
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)->and($vat->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a malformed structure as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a wrong length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a bad mod-23 check letter as InvalidChecksum', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('derives the check letter from the mod-23 alphabet (matching the OECD example)', function (): void {
    // 1234567: Σ (8-i)·dᵢ = 8+14+18+20+20+18+14 = 112; 112 mod 23 = 20; alphabet[20] = 'T'.
    $alphabet = 'WABCDEFGHIJKLMNOPQRSTUV';

    expect($alphabet[112 % 23])->toBe('T')
        ->and(Vat::isValid('1234567T'))->toBeTrue()
        // The 9× trailing-letter term (second OECD example 1497955KA):
        ->and(Vat::isValid('1497955KA'))->toBeTrue();
});

it('confines the check letter to the 23-letter alphabet (X/Y/Z can never result)', function (): void {
    // A trailing X/Y/Z is not in the alphabet -> InvalidFormat, never a check letter.
    expect(Vat::check('1234567X'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and(Vat::check('1234567Y'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and(Vat::check('1234567Z'))->toBe(GenericInvalidReason::InvalidFormat);
});

it('implements the core contracts and exposes value/compact', function (): void {
    $vat = new Vat('1234567T');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('1234567T')
        ->and($vat->compact())->toBe('1234567T')
        ->and((string) $vat)->toBe('1234567T')
        ->and($vat->jsonSerialize())->toBe('1234567T');
});

it('preserves the national number under the IE prefix', function (): void {
    $vat = new Vat('1497955KA');
    $eu = Stdnum\EU\Vat::fromNational($vat);

    expect($eu->prefix)->toBe('IE')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('1497955KA');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('1234567T');
    $two = new Vat('1497955KA');

    expect($vat->format())->toBe('1234567T')
        ->and($vat->format(VatFormat::Raw))->toBe('1234567T')
        ->and($vat->format(VatFormat::Masked))->toBe('*******T')
        ->and($vat->format(VatFormat::Separated))->toBe('IE1234567T')
        ->and($two->format(VatFormat::Masked))->toBe('*******KA');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('6238994F'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('6238994F'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('6238994F');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('accepts a suffix Revenue publishes but nobody values, without claiming a checksum (Irish VAT suffixes)', function (string $vat): void {
    // T/X/Z are in Revenue's `[A-ITWXZ]` and in no published LetterToNumber
    // mapping, so the check letter is not computable. The value is accepted on
    // structure — and says so: its per-value corroboration set is EMPTY, so
    // detect() cannot rank it as though a check digit had cleared.
    expect(Vat::check($vat))->toBeNull()
        ->and(Vat::parse($vat)->corroborations())->toBe([]);
})->with(TestVectors::SUFFIX_UNCHECKED);

it('keeps the check position and the suffix as two different alphabets (Irish VAT suffixes)', function (): void {
    // X/Y/Z in the CHECK position stay InvalidFormat: the mod-23 output alphabet
    // can never produce them. Conflating this with the suffix set is the defect
    // Irish VAT suffixes repaired, so both directions are pinned here together.
    foreach (TestVectors::INVALID_FORMAT_CHECK_POSITION as $vat) {
        expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
    }
    foreach (TestVectors::INVALID_FORMAT_SUFFIX as $vat) {
        expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
    }
});

it('claims the checksum only where the contribution is published (Irish VAT suffixes)', function (): void {
    // The complement of the test above: every value whose suffix IS valued
    // reports the Checksum dimension, because one was actually computed.
    foreach (['1234567T', '1234567FA', '1234577IA', '1234567TW', '4F00451E'] as $vat) {
        expect(Vat::parse($vat)->corroborations())->toBe([Corroboration::Checksum]);
    }
});

/*
 * Taxes Consolidation Act 1997, s. 885(1): an individual's "tax reference
 * number" includes "the registration number of that person for the purposes of
 * value-added tax" (Revenue's Notes for Guidance, Finance Act 2025 edition, restate
 * it). So the type is issued to natural persons and serves as a tax reference
 * (IE VAT, Registry and detection).
 */
it('is found under a tax scope and under a person scope', function (): void {
    foreach ([Stdnum\Kind::Tax, Stdnum\Kind::Person] as $kind) {
        $found = array_values(array_filter(
            Stdnum\Stdnum::detect('1234567T', Stdnum\Detection\Scope::kind($kind))->all(),
            static fn (Stdnum\Detection\Candidate $c): bool => $c->id === Vat::class,
        ));

        expect($found)->toHaveCount(1, "1234567T is not a {$kind->value}-scope candidate")
            ->and($found[0]->hasKind($kind))->toBeTrue();
    }
});

/*
 * Revenue eBrief 03/13 (24 January 2013): since 2013 the second letter of a
 * non-individual's number (limited companies, trusts, partnerships, unincorporated
 * bodies) is H. Such a value cannot be a natural person's, so it is a tax-scope
 * candidate but never a person-scope one (Registry and detection: a value's facets are those of
 * its branch).
 */
it('reports a ninth-letter-H number as a tax number but never as a person', function (): void {
    $kinds = Vat::parse('6238994JH')->kinds();
    expect($kinds)->toContain(Stdnum\Kind::Tax)
        ->and($kinds)->not->toContain(Stdnum\Kind::Person);

    $ids = static fn (Stdnum\Kind $kind): array => array_map(
        static fn (Stdnum\Detection\Candidate $c): string => $c->id,
        Stdnum\Stdnum::detect('6238994JH', Stdnum\Detection\Scope::kind($kind))->all(),
    );

    expect($ids(Stdnum\Kind::Tax))->toContain(Vat::class)
        ->and($ids(Stdnum\Kind::Person))->not->toContain(Vat::class);
});

it('describes both accepted Irish VAT formats when reporting an invalid format', function (): void {
    expect(fn () => Vat::parse('4F0045XE'))->toThrow(
        InvalidVatException::class,
        'Irish VAT has an invalid format: seven digits and one or two check letters, or an old-style number with a letter or +/* in second position.',
    );
});
