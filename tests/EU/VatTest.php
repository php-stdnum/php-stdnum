<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\BranchCorroborated;
use Stdnum\Contract\BranchFaceted;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\Validator;
use Stdnum\CZ\Vat as CzechVat;
use Stdnum\DE\Vat as GermanVat;
use Stdnum\EU\InvalidVatException;
use Stdnum\EU\Vat;
use Stdnum\EU\VatFormat;
use Stdnum\FR\Vat as FrenchVat;
use Stdnum\GenericInvalidReason;
use Stdnum\Iso;
use Stdnum\IT\PartitaIva\PartitaIva;
use Stdnum\Kind;
use Stdnum\Tests\EU\TestVectors;
use Stdnum\Verification\ExistenceVerifiable;

/** The evidence the national delegate itself reports (per-value if it refines). */
function delegateEvidence(object $delegate): array
{
    return $delegate instanceof BranchCorroborated
        ? $delegate->corroborations()
        : $delegate::corroboration();
}

it('dispatches a prefixed EU VAT to its national validator', function (string $input, string $prefix, string $canonical): void {
    expect(Vat::check($input))->toBeNull();
    $vat = Vat::parse($input);

    expect($vat->value())->toBe($canonical)
        ->and($vat->compact())->toBe($canonical)
        ->and($vat->prefix)->toBe($prefix);
})->with(TestVectors::DISPATCHES);

it('resolves the country from the parsed prefix (IT, DE, EL→GR)', function (): void {
    expect(Vat::parse('IT70000000011')->country)->toBe(Iso::IT)
        ->and(Vat::parse('DE135792460')->country)->toBe(Iso::DE)
        ->and(Vat::parse('EL060000009')->country)->toBe(Iso::GR)
        ->and(Vat::parse('GR060000009')->country)->toBe(Iso::GR);
});

it('canonicalizes a friendly GR prefix to EL for the value and the VIES country code', function (): void {
    // VIES keys Greece under EL and rejects GR (INVALID_INPUT), so a GR-prefixed
    // VAT must not reach the service as GR.
    $fromGr = Vat::parse('GR060000009');
    $fromEl = Vat::parse('EL060000009');

    expect($fromGr->prefix)->toBe('EL')
        ->and($fromGr->value())->toBe('EL060000009')
        ->and($fromGr->existenceCountryCode())->toBe('EL')
        ->and($fromGr->existenceNationalNumber())->toBe('060000009')
        ->and($fromEl->existenceCountryCode())->toBe('EL');
});

it('normalizes separators, case and whitespace to the canonical form', function (string $input, string $canonical): void {
    expect(Vat::parse($input)->value())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('maps a VAT prefix to its member state, handling the Greek EL→GR quirk', function (string $prefix, string $iso): void {
    expect(Vat::countryFor($prefix))->toBe(Iso::from($iso));
})->with(TestVectors::PREFIX_RESOLVES);

it('refuses to resolve unknown prefixes and the EU self-prefix', function (string $prefix): void {
    expect(Vat::countryFor($prefix))->toBeNull();
})->with(TestVectors::PREFIX_UNRESOLVED);

it('rejects a recognized-but-unregistered country as InvalidComponent', function (string $input): void {
    expect(Vat::check($input))->toBe(GenericInvalidReason::InvalidComponent);
})->with(TestVectors::UNSUPPORTED_COUNTRY);

it('rejects a malformed prefix as InvalidFormat', function (string $input): void {
    expect(Vat::check($input))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a doubled country prefix as InvalidFormat — no second strip (Vat and online verification)', function (string $input): void {
    // The national validator would strip its own prefix a second time; routing
    // through fromNationalNumber() rejects the residual prefix instead.
    expect(Vat::check($input))->toBe(GenericInvalidReason::InvalidFormat)
        ->and(Vat::isValid($input))->toBeFalse();
})->with(TestVectors::DOUBLED_PREFIX);

it('still validates letter-led national numbers through a single prefix (ES CIF/NIE, IE)', function (string $input): void {
    // Regression guard for the doubled-prefix fix (Vat and online verification): numbers whose bare
    // national form begins with a letter must not be mistaken for a doubled prefix.
    expect(Vat::isValid($input))->toBeTrue()
        ->and(Vat::check($input))->toBeNull();
})->with(TestVectors::LETTER_LED_VALID);

it('propagates the national validator\'s own reason when the prefix routed', function (): void {
    // DE with a broken ISO 7064 check digit → the national InvalidChecksum, not a dispatch error.
    expect(Vat::check('DE891132455'))->toBe(GenericInvalidReason::InvalidChecksum)
        // IT with a non-digit → the national InvalidFormat.
        ->and(Vat::check('IT0011586095X'))->toBe(GenericInvalidReason::InvalidFormat)
        // IT with the wrong length → the national InvalidLength.
        ->and(Vat::check('IT0011586095'))->toBe(GenericInvalidReason::InvalidLength);
});

it('is a pure facade — the dispatched verdict equals the national verdict directly', function (): void {
    // No duplicated national logic: routing IT/DE through EU\Vat agrees with
    // the standalone national validators digit-for-digit.
    expect(Vat::isValid('IT70000000011'))->toBe(PartitaIva::isValid('70000000011'))
        ->and(Vat::isValid('IT00115860950'))->toBe(PartitaIva::isValid('00115860950'))
        ->and(Vat::isValid('DE135792460'))->toBe(GermanVat::isValid('135792460'))
        ->and(Vat::isValid('DE891132455'))->toBe(GermanVat::isValid('891132455'));
});

it('implements the core contracts and exposes value/compact', function (): void {
    $vat = new Vat('DE135792460');

    expect($vat)->toBeInstanceOf(Validator::class)
        ->toBeInstanceOf(Formattable::class)
        ->toBeInstanceOf(Detectable::class)
        ->toBeInstanceOf(ExistenceVerifiable::class)
        ->and($vat->value())->toBe('DE135792460')
        ->and($vat->compact())->toBe('DE135792460')
        ->and((string) $vat)->toBe('DE135792460')
        ->and($vat->jsonSerialize())->toBe('DE135792460');
});

it('exposes the VIES inputs from the parsed prefix and national number', function (): void {
    $it = new Vat('IT70000000011');
    $de = new Vat('DE135792460');

    expect($it->existenceCountryCode())->toBe('IT')
        ->and($it->existenceNationalNumber())->toBe('70000000011')
        ->and($de->existenceCountryCode())->toBe('DE')
        ->and($de->existenceNationalNumber())->toBe('135792460');
});

it('formats raw and separated', function (): void {
    $vat = new Vat('DE135792460');

    expect($vat->format())->toBe('DE135792460')
        ->and($vat->format(VatFormat::Raw))->toBe('DE135792460')
        ->and($vat->format(VatFormat::Separated))->toBe('DE 135792460');
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Vat::parse('DE891132455'))->toThrow(InvalidVatException::class);
    expect(Vat::tryParse('DE891132455'))->toBeNull();

    $reason = null;
    try {
        Vat::parse('ZZ372000000'); // an unknown country prefix
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidComponent);
});

it('inherits its delegate\'s branch corroboration and never exceeds it', function (string $euInput, string $national, string $delegateClass): void {
    // The dispatcher credits exactly the evidence established by the delegate.
    $delegate = $delegateClass::parse($national);
    $expected = delegateEvidence($delegate);
    $eu = Vat::parse($euInput);

    expect($eu)->toBeInstanceOf(BranchCorroborated::class)
        ->and($eu->corroborations())->toBe($expected)
        // The invariant: a facade's depth cannot exceed its delegate's.
        ->and(count($eu->corroborations()))->toBeLessThanOrEqual(count($expected));
})->with([
    'CZ leading-6 structure-only → []' => ['CZ612402963', '612402963', CzechVat::class],
    'FR 000-pseudo-SIREN + alpha key → []' => ['FRAA000000001', 'AA000000001', FrenchVat::class],
    'DE normal checksum → [Checksum]' => ['DE135792460', '135792460', GermanVat::class],
]);

it('drops the facade to depth 0 for a structure-only national branch', function (): void {
    // The probes that reproduced the defect: the EU wrapper no longer manufactures
    // checksum evidence its delegate never added.
    expect(Vat::parse('CZ612402963')->corroborations())->toBe([])
        ->and(Vat::parse('FRAA000000001')->corroborations())->toBe([])
        ->and(Vat::parse('DE135792460')->corroborations())->toBe([Corroboration::Checksum]);
});

it('propagates the delegate\'s per-value facets through the facade (Registry and detection)', function (string $euInput, array $expected): void {
    // The facade has no identity of its own (it validates a member state's national
    // number, not an identifier of the Union), so it advertises exactly what its
    // routed national number turned out to be — the analogue of corroborations().
    // Before this, an EU-scope match dropped every delegate facet down to the bare
    // {vat} of the dispatcher's own #[NumberType].
    $eu = Vat::parse($euInput);

    expect($eu)->toBeInstanceOf(BranchFaceted::class)
        ->and($eu->kinds())->toBe($expected);
})->with([
    'ES K-form NIF → person' => ['ESK0000000T', [Kind::Vat, Kind::Tax, Kind::Person]],
    'PT natural-person NIF' => ['PT111111110', [Kind::Vat, Kind::Person, Kind::Tax]],
    'CY individual-range TIC' => ['CY00112233T', [Kind::Vat, Kind::Person]],
    'HR OIB — vat+tax+company+person (Registry and detection)' => ['HR70000000004', [Kind::Vat, Kind::Company, Kind::Person, Kind::Tax]],
    'SI davčna — vat+tax+person possibility' => ['SI30000009', [Kind::Vat, Kind::Company, Kind::Person, Kind::Tax]],
    'CZ RČ form — a natural person' => ['CZ7103194175', [Kind::Vat, Kind::Tax, Kind::Person]],
    'CZ IČO — a legal person' => ['CZ81716753', [Kind::Vat, Kind::Tax, Kind::Company]],
    'CZ leading-6 VČP — an individual or a legal entity' => ['CZ612402963', [Kind::Vat, Kind::Tax, Kind::Person, Kind::Company]],
    'ES CIF — a legal person or entity' => ['ESB60637865', [Kind::Vat, Kind::Tax, Kind::Company]],
    'PT entity-range NIF' => ['PT500000000', [Kind::Vat, Kind::Tax, Kind::Company]],
    'DE checksum-only VAT — vat+company' => ['DE135792460', [Kind::Vat, Kind::Company]],
]);

it('reports a valid VAT number with the suffix EX as the cross-border SME scheme\'s EX number', function (string $ex): void {
    // Directive 2006/112/EC art. 284(3), as replaced by Directive (EU) 2020/285: the
    // small enterprise's individual identification number "shall have the suffix
    // “EX”, or the suffix “EX” shall be added to that number", and a Member State may
    // use the VAT number already allocated (row eu-sme-ex-number, EU VAT). That base
    // is the one the value alone can decide: a valid VAT number followed by EX.
    $parseReason = null;
    try {
        Vat::parse($ex);
    } catch (InvalidVatException $e) {
        $parseReason = $e->reason;
    }

    expect(Vat::check($ex))->toBe(GenericInvalidReason::UnsupportedIdentifierClass)
        ->and($parseReason)->toBe(GenericInvalidReason::UnsupportedIdentifierClass)
        ->and(Vat::isValid($ex))->toBeFalse();
})->with([
    // One synthetic valid VAT number per member state, each followed by EX.
    'AT' => ['ATU12345675EX'], 'BE' => ['BE0700000005EX'], 'BG' => ['BG700000007EX'],
    'CY' => ['CY18260022BEX'], 'CZ' => ['CZ81716753EX'], 'DE' => ['DE135792460EX'],
    'DK' => ['DK31000009EX'], 'EE' => ['EE123456780EX'], 'EL' => ['EL123456783EX'],
    'ES' => ['ESB60637865EX'], 'FI' => ['FI30000001EX'], 'FR' => ['FR73700000003EX'],
    'HR' => ['HR70000000004EX'], 'HU' => ['HU71000000EX'], 'IE' => ['IE1234567TEX'],
    'IT' => ['IT70000000011EX'], 'LT' => ['LT210000011EX'], 'LU' => ['LU10000356EX'],
    'LV' => ['LV52000000000EX'], 'MT' => ['MT12345671EX'], 'NL' => ['NL000000000B01EX'],
    'PL' => ['PL1234563218EX'], 'PT' => ['PT111111110EX'], 'RO' => ['RO71000000EX'],
    'SE' => ['SE556123456701EX'], 'SI' => ['SI30000009EX'], 'SK' => ['SK2000000002EX'],
    // The Commission's SME service and Bulgaria's ЗДДС чл. 168ж write a hyphen.
    'BG with -EX' => ['BG700000007-EX'],
    'lower case' => ['de135792460ex'],
]);

it('keeps the national reason for an EX-like value whose base is not a valid VAT number', function (string $value): void {
    expect(Vat::check($value))->toBe(GenericInvalidReason::InvalidFormat);
})->with([
    'base with a wrong check digit' => ['DE891132455EX'],
    'XE, not EX' => ['DE135792460XE'],
    'EX twice' => ['DE135792460EXEX'],
    'EX inside the number' => ['DE13579EX2460'],
    'a valid number, EX, then more' => ['DE135792460EX1'],
    'EX and no number' => ['DEEX'],
    'E alone' => ['DE135792460E'],
]);

it('leaves a valid Irish VAT number that ends in EX valid (Irish VAT suffixes)', function (): void {
    // Revenue's suffix X is accepted on structure, so IE1000000EX is an Irish VAT
    // number with check letter E and suffix X: a suffix-only EX matcher would have
    // claimed it.
    expect(Vat::check('IE1000000EX'))->toBeNull();
});
