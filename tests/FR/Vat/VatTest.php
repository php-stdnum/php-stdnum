<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Algorithm\Luhn;
use Stdnum\Contract\BranchCorroborated;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\NationalVatNumber;
use Stdnum\Contract\Validator;
use Stdnum\FR\InvalidVatException;
use Stdnum\FR\Vat;
use Stdnum\FR\VatFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\FR\Vat\TestVectors;

it('validates the numeric, Monaco and alphanumeric anchors', function (string $vat): void {
    expect(Vat::isValid($vat))->toBeTrue()
        ->and(Vat::check($vat))->toBeNull();
})->with(TestVectors::VALID);

it('enforces the numeric key via the mod-97 formula', function (string $vat): void {
    // key == (SIREN·100 + 12) mod 97, and the SIREN itself is Luhn-valid.
    $siren = substr($vat, 2);

    expect((int) substr($vat, 0, 2))->toBe((int) ($siren.'12') % 97)
        ->and(Luhn::isValid($siren))->toBeTrue();
})->with(TestVectors::VALID_NUMERIC_KEY);

it('accepts the Monaco 000-prefixed number despite a non-Luhn SIREN', function (): void {
    // 15000000001: SIREN 000000001 is not Luhn-valid, but Monaco numbers are
    // exempt; the numeric key 15 still checks out.
    expect(Luhn::isValid('000000001'))->toBeFalse()
        ->and(Vat::isValid('15000000001'))->toBeTrue();
});

it('normalizes separators, whitespace, case and a leading FR prefix', function (string $input, string $canonical): void {
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)
        ->and($vat->compact())->toBe($canonical)
        ->and($vat->siren)->toBe(substr($canonical, 2));
})->with(TestVectors::NORMALIZES);

it('accepts alphanumeric keys the oracle rejects (unsourced formula deferred to VIES)', function (string $vat): void {
    // FR VAT (n° TVA) permissive posture: structure + SIREN Luhn only for letter keys.
    expect(Vat::isValid($vat))->toBeTrue();
})->with(TestVectors::VALID_PERMISSIVE);

it('reports branch-level corroboration: [] for a structure-only branch, [Checksum] otherwise', function (): void {
    // A checksum is only *cleared* when a checksum dimension actually ran: the
    // numeric-key mod-97 formula, or the SIREN Luhn on a real (non-000) SIREN.
    expect(new Vat('73700000003'))->toBeInstanceOf(BranchCorroborated::class)
        ->and((new Vat('73700000003'))->corroborations())->toBe([Corroboration::Checksum])  // numeric key formula
        ->and((new Vat('15000000001'))->corroborations())->toBe([Corroboration::Checksum])  // Monaco: numeric key still checked
        ->and((new Vat('0B730000007'))->corroborations())->toBe([Corroboration::Checksum]); // alpha key, real SIREN Luhn-checked

    // The one structure-only branch: an alphanumeric key AND a 000-prefixed
    // pseudo-SIREN — both checksum dimensions skipped, so nothing is corroborated.
    // (Synthetic specimen; this branch is a documented residual false positive,
    // FR VAT (n° TVA).) It must not outrank a value that actually cleared a checksum.
    expect((new Vat('AA000000001'))->corroborations())->toBe([]);
});

it('rejects a wrong character class as InvalidFormat', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a wrong length as InvalidLength', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a bad numeric key or a non-Luhn SIREN as InvalidChecksum', function (string $vat): void {
    expect(Vat::check($vat))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('implements the core contracts and exposes value/compact/key/siren', function (): void {
    $vat = new Vat('73700000003');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->and($vat)->toBeInstanceOf(Formattable::class)
        ->and($vat)->toBeInstanceOf(NationalVatNumber::class)
        ->and($vat->value())->toBe('73700000003')
        ->and($vat->compact())->toBe('73700000003')
        ->and($vat->key)->toBe('73')
        ->and($vat->siren)->toBe('700000003')
        ->and((string) $vat)->toBe('73700000003')
        ->and($vat->jsonSerialize())->toBe('73700000003');
});

it('preserves the national number under the FR prefix', function (): void {
    $vat = new Vat('73700000003');
    $eu = Stdnum\EU\Vat::fromNational($vat);

    expect($eu->prefix)->toBe('FR')
        ->and($eu->toNational())->toEqual($vat)
        ->and($eu->toNational()->value())->toBe('73700000003');
});

it('formats raw / masked / separated', function (): void {
    $vat = new Vat('73700000003');

    expect($vat->format())->toBe('73700000003')
        ->and($vat->format(VatFormat::Raw))->toBe('73700000003')
        ->and($vat->format(VatFormat::Masked))->toBe('********003')
        ->and($vat->format(VatFormat::Separated))->toBe('73 700 000 003');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('24895598514'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('24895598514'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('24895598514');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('accepts a national key of FR with or without the country prefix, and rejects a 15-character doubled prefix', function (): void {
    // The key is parsed by width (French VAT keys and SIREN arithmetic): `FR700000003` is key `FR` over SIREN
    // 700000003, not a doubled country prefix. DGFiP lists live registrations of
    // this shape; this value is synthetic.
    expect(Vat::check('FR700000003'))->toBeNull()
        ->and(Vat::check('FRFR700000003'))->toBeNull()
        ->and(Stdnum\EU\Vat::check('FRFR700000003'))->toBeNull()
        ->and(Vat::parse('FR700000003')->key)->toBe('FR')
        ->and(Vat::parse('FR700000003')->siren)->toBe('700000003');

    // A genuinely doubled prefix is 15 characters and still refused, on both paths.
    expect(Vat::check('FRFRFR700000003'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(Stdnum\EU\Vat::check('FRFRFR700000003'))->not->toBeNull();
});

it('accepts a correct mod-97 key over a non-Luhn SIREN, rejects a wrong key, and still Luhn-checks an alphanumeric key', function (): void {
    // SIREN Luhn is not a VAT rule (French VAT keys and SIREN arithmetic): 123456780 fails Luhn, and the
    // mod-97 key 05 over it is correct. Synthetic values.
    expect(Vat::check('05123456780'))->toBeNull()
        ->and(Vat::check('06123456780'))->toBe(GenericInvalidReason::InvalidChecksum)
        // On the alphanumeric branch no key algorithm is published, so Luhn over
        // the SIREN is the only evidence and still applies.
        ->and(Vat::check('AB123456780'))->toBe(GenericInvalidReason::InvalidChecksum);
});

it('groups distinct SIREN fields after the French VAT key', function (): void {
    // Synthetic SIREN with Luhn digit 5 and numeric VAT key 31.
    expect(Vat::parse('31000123455')->format(VatFormat::Separated))->toBe('31 000 123 455');
});
