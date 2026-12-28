<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BE\Vat as BeVat;
use Stdnum\BG\Vat as BgVat;
use Stdnum\Contract\Fakeable;
use Stdnum\CZ\Rc as CzRc;
use Stdnum\DE\IdNr as DeIdNr;
use Stdnum\DE\Svnr as DeSvnr;
use Stdnum\DE\Vat as DeVat;
use Stdnum\DK\Cpr as DkCpr;
use Stdnum\ES\Vat as EsVat;
use Stdnum\EU\Vat as EuVat;
use Stdnum\FI\Hetu as FiHetu;
use Stdnum\GB\Vat as GbVat;
use Stdnum\GenericInvalidReason;
use Stdnum\GR\Amka as GrAmka;
use Stdnum\HU\Adoazonosito as HuAdoazonosito;
use Stdnum\HU\Vat as HuVat;
use Stdnum\InvalidNumberException;
use Stdnum\LT\AsmensKodas;
use Stdnum\LU\LegalMatricule;
use Stdnum\LU\Matricule as LuMatricule;
use Stdnum\NL\Bsn as NlBsn;
use Stdnum\PL\Vat as PlVat;
use Stdnum\PT\CitizenCard;
use Stdnum\PT\Vat as PtVat;
use Stdnum\Registry\Registry;
use Stdnum\Registry\UnsupportedIdentifiers;
use Stdnum\Support\VatSeparators;

/*
 * check() identifies a declared unsupported class, such as a Lithuanian ILTU
 * foreigner code. isValid() still returns false for the selected type.
 */

it('reports a declared unsupported class distinctly from a malformed value', function (string $class, string $value): void {
    expect($class::check($value))->toBe(GenericInvalidReason::UnsupportedIdentifierClass)
        ->and($class::isValid($value))->toBeFalse();
})->with([
    'LT ILTU foreigner code (leading 9)' => [AsmensKodas::class, '90001010005'],
    'CZ EČP insured-person number (day +40)' => [CzRc::class, '8401456008'],
    'EU IOSS number (IM + 10 digits)' => [EuVat::class, 'IM3721234567'],
    'EU IOSS intermediary number (IN + 10 digits)' => [EuVat::class, 'IN5280012345'],
    'BE establishment unit (leading 2, mod-97 complement)' => [BeVat::class, '2000000042'],
    'BE establishment unit (leading 8, mod-97 complement)' => [BeVat::class, '8123456723'],
    // Core 700000007 is the BG\Vat synthetic anchor; the 13th digit exercises each
    // branch of the published rule (2,7,3,5; the 4,9,5,7 fallback; both 10 -> 0).
    'BG 13-digit ЕИК (2,7,3,5 path)' => [BgVat::class, '7000000070003'],
    'BG 13-digit ЕИК (4,9,5,7 fallback)' => [BgVat::class, '7000000070087'],
    'BG 13-digit ЕИК (both remainders 10, digit 0)' => [BgVat::class, '7000000070130'],
    // Core 135792460 is the DE\Vat synthetic anchor (ISO 7064 MOD 11,10 valid).
    'DE W-IdNr (core + Unterscheidungsmerkmal 00001)' => [DeVat::class, 'DE13579246000001'],
    'DE W-IdNr without the DE prefix (DE\\Vat strips it before the length check)' => [DeVat::class, '13579246000002'],
    // Synthetic AAAA MM JJ NN C values; each pins one branch of the two series of
    // RGD 16 mars 1994 Art. 1er (r = weighted sum mod 11). That text applied to
    // natural persons until 2013-12-06 (RGD 28 novembre 2013, Art. 8).
    'LU historical matricule (series 1: 11 - r)' => [LuMatricule::class, '19750615018'],
    'LU historical matricule (series 1: remainder 0 gives 0)' => [LuMatricule::class, '19830909020'],
    'LU historical matricule (series 2: 12 - r)' => [LuMatricule::class, '19620312006'],
    'LU historical matricule (series 2: remainder 0 gives 1)' => [LuMatricule::class, '19830909021'],
    'LU historical matricule (series 2: remainder 1 gives 0)' => [LuMatricule::class, '19911130010'],
    'LU historical matricule (month and day unknown, 00 00)' => [LuMatricule::class, '19500000018'],
    // Greek letters are written as code points: Α Β Κ Χ Ρ Ι look exactly like the
    // Latin A B K X P I, which are not the decree's characters.
    'GR Προσωπικός Αριθμός (ΑΒΚ + ΑΦΜ)' => [GrAmka::class, "\u{0391}\u{0392}\u{039A}123456783"],
    'GR Προσωπικός Αριθμός (12Χ + ΑΦΜ)' => [GrAmka::class, "12\u{03A7}044007127"],
    'ES K NIF with a letter in the middle' => [EsVat::class, 'K1A23456X'],
    'ES L NIF with a letter in the middle' => [EsVat::class, 'L12345A6B'],
    'ES M NIF with an all-letter middle' => [EsVat::class, 'MABCDEFGZ'],
]);

it('does not recognise a gap class by a shape the authority never published', function (): void {
    // The legal exception has no published sequence marker. The observed
    // government entries carry ordinary nonzero sequences.
    expect(LegalMatricule::check('20262000002'))->toBe(GenericInvalidReason::InvalidComponent)
        ->and(UnsupportedIdentifiers::classify(LegalMatricule::class, '20262000002'))->toBeNull();
});

it('still reports an ordinary malformed value as malformed', function (string $class, string $value): void {
    // The new reason must not swallow real errors: a mistyped number of the
    // type's OWN class keeps its specific reason.
    $reason = $class::check($value);

    expect($reason)->not->toBe(GenericInvalidReason::UnsupportedIdentifierClass)
        ->and($reason)->not->toBeNull();
})->with([
    'LT asmens kodas, bad checksum' => [AsmensKodas::class, '33309240065'],
    'CZ rodné číslo, bad checksum' => [CzRc::class, '7103194176'],
    'LU matricule, legal form outside 20..99' => [LegalMatricule::class, '20241900013'],
]);

it('classifies only entries that carry a decidable matcher', function (): void {
    // A gap whose authority publishes no distinguishing shape -- a Swedish GD
    // number cannot be told from an organisationsnummer without the register --
    // stays documentation-only, and the registry is explicit about which is which
    // rather than guessing.
    $withMatcher = array_filter(
        UnsupportedIdentifiers::all(),
        static fn (array $e): bool => isset($e['matches']),
    );

    expect($withMatcher)->not->toBeEmpty();

    foreach ($withMatcher as $entry) {
        expect(is_callable($entry['matches']))->toBeTrue();
        expect(class_exists($entry['relatedType']))->toBeTrue();
    }
});

it('never classifies a valid value of the type as unsupported', function (): void {
    // The matcher runs only on the failure path, but a bug that let it fire on a
    // good value would turn a valid identifier into an "unsupported class".
    expect(AsmensKodas::check('33309240064'))->toBeNull()
        ->and(UnsupportedIdentifiers::isDeclaredClass(AsmensKodas::class, '33309240064'))->toBeFalse();
});

it('never claims a valid value of the refusing type', function (string $type, string $value): void {
    // The same guarantee for every refusing type that gained a matcher: the
    // register must agree with the type's own verdict that the value is valid.
    expect($type::check($value))->toBeNull()
        ->and(UnsupportedIdentifiers::isDeclaredClass($type, $value))->toBeFalse();
})->with([
    'EU VAT routed to DE (valid USt-IdNr)' => [EuVat::class, 'DE135792460'],
    'BE VAT (valid enterprise number)' => [BeVat::class, '0700000005'],
    'BG VAT (valid 9-digit ЕИК)' => [BgVat::class, '700000007'],
    'DE VAT (valid USt-IdNr)' => [DeVat::class, 'DE135792460'],
    'LU matricule (published illustrative 13-digit)' => [LuMatricule::class, '1893120105732'],
    'GR AMKA (algorithm-constructed)' => [GrAmka::class, '15038512347'],
    'ES VAT (all-digit K NIF, mod-23 control)' => [EsVat::class, 'K1234567L'],
    'DE IdNr (algorithm-constructed)' => [DeIdNr::class, '72148693092'],
    'DK CPR (algorithm-constructed)' => [DkCpr::class, '2110620578'],
    'FI HETU (DVV published example)' => [FiHetu::class, '131052-308T'],
    'HU adóazonosító jel (published exam example)' => [HuAdoazonosito::class, '8347566259'],
    'NL BSN (algorithm-constructed)' => [NlBsn::class, '123456782'],
    'PT NIF (published anchor)' => [PtVat::class, '111111110'],
    // Valid as an Irish VAT number (suffix X, Irish VAT suffixes) although it ends in EX.
    'EU VAT routed to IE, ending in EX' => [EuVat::class, 'IE1000000EX'],
]);

it('reports the same reason on every public path', function (string $class, string $value): void {
    // Each public validation path uses the same class and reason.
    $parseReason = null;
    try {
        $class::parse($value);
    } catch (InvalidNumberException $e) {
        $parseReason = $e->reason;
    }

    expect($class::check($value))->toBe(GenericInvalidReason::UnsupportedIdentifierClass)
        ->and($parseReason)->toBe(GenericInvalidReason::UnsupportedIdentifierClass);
})->with([
    'LT ILTU foreigner code (leading 9)' => [AsmensKodas::class, '90001010005'],
    'CZ EČP insured-person number (day +40)' => [CzRc::class, '8401456008'],
    'EU IOSS number (IM + 10 digits)' => [EuVat::class, 'IM3721234567'],
    'EU IOSS intermediary number (IN + 10 digits)' => [EuVat::class, 'IN5280012345'],
    'BE establishment unit (leading 2, mod-97 complement)' => [BeVat::class, '2000000042'],
    // The dispatcher carries the national reason through unchanged (EU VAT).
    'BE establishment unit through the EU dispatcher' => [EuVat::class, 'BE8123456723'],
    'BG 13-digit ЕИК of a branch or subdivision' => [BgVat::class, '7000000070087'],
    // The printed form carries a hyphen before the Unterscheidungsmerkmal (BZSt).
    'DE W-IdNr in its printed form' => [DeVat::class, 'DE135792460-00001'],
    'DE W-IdNr through the EU dispatcher' => [EuVat::class, 'DE13579246000001'],
    'LU historical 11-digit matricule' => [LuMatricule::class, '19750615018'],
    'GR Προσωπικός Αριθμός (Ρ0Ι + ΑΦΜ)' => [GrAmka::class, "\u{03A1}0\u{0399}098765430"],
    'ES K/L/M NIF with a letter in the middle' => [EsVat::class, 'L12345A6B'],
    'ES K/L/M NIF through the EU dispatcher' => [EuVat::class, 'ESK1A23456X'],
    'PT Cartão de Cidadão document number through the EU dispatcher' => [EuVat::class, 'PT000000000ZZ4'],
]);

it('classifies only after format and length, so a malformed value keeps its own reason', function (): void {
    // The registry predicates are broader than complete validation, so running the
    // classification first would let it swallow real structural errors.
    // Both of these match the registry predicate's shape loosely enough that a
    // classification running first would have claimed them.
    expect(CzRc::check('84014512X4'))->toBe(GenericInvalidReason::InvalidFormat)
        ->and(CzRc::check('840145123456'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(AsmensKodas::check('9000101000'))->toBe(GenericInvalidReason::InvalidLength)
        // XI-prefixed with nine digits but failing the GB mod-97 body check, so not a
        // well-formed Northern Ireland VAT number and not claimed as the XI class.
        ->and(EuVat::check('XI123456789'))->toBe(GenericInvalidReason::InvalidComponent)
        // Eleven digits whose shape the full adószám matcher does not claim.
        ->and(HuVat::check('12345678123'))->toBe(GenericInvalidReason::InvalidLength);
});

it('keeps the ordinary reason for a value that misses one clause of a declared class', function (string $type, string $value, GenericInvalidReason $reason): void {
    // Each value fails exactly ONE clause its class's matcher implements, so it is
    // not that class: the register must not claim it and the refusing type must
    // report the reason it always reported. A matcher that dropped the clause
    // would turn this reason into UnsupportedIdentifierClass.
    expect(UnsupportedIdentifiers::classify($type, $value))->toBeNull()
        ->and($type::check($value))->toBe($reason);
})->with([
    'IOSS: IM + 9 digits (width clause)' => [EuVat::class, 'IM372123456', GenericInvalidReason::InvalidComponent],
    'IOSS: IM + 11 digits (width clause)' => [EuVat::class, 'IM37212345678', GenericInvalidReason::InvalidComponent],
    'IOSS: a letter in the 10-digit body (digits clause)' => [EuVat::class, 'IM37212345A7', GenericInvalidReason::InvalidComponent],
    'IOSS intermediary: IN + 9 digits (width clause)' => [EuVat::class, 'IN528001234', GenericInvalidReason::InvalidComponent],
    'IOSS intermediary: IN + 11 digits (width clause)' => [EuVat::class, 'IN52800123456', GenericInvalidReason::InvalidComponent],
    'IOSS intermediary: a letter in the 10-digit body (digits clause)' => [EuVat::class, 'IN52800123X5', GenericInvalidReason::InvalidComponent],
    // RSZ DmfA zone 00042 bounds the first digit at 2..8; the KBO webservice filter
    // admits 9, but a leading 9 is the unofficial branch Id, not an establishment unit.
    'BE: leading 9 with a valid mod-97 complement (2..8 clause)' => [BeVat::class, '9000000092', GenericInvalidReason::InvalidComponent],
    'BE: leading 2, wrong control (mod-97 clause)' => [BeVat::class, '2000000043', GenericInvalidReason::InvalidComponent],
    // body mod 97 = 0, so the producible control is 97; the 00 spelling satisfies a
    // whole-number congruence but not the literal complement (BE VAT (ondernemingsnummer)).
    'BE: control 00 for a body whose complement is 97 (literal-complement clause)' => [BeVat::class, '2000004200', GenericInvalidReason::InvalidComponent],
    // 700000008 fails the 9-digit ЕИК check, while the 13th digit is right for it.
    'BG: 13 digits, first nine not a valid ЕИК (core clause)' => [BgVat::class, '7000000080005', GenericInvalidReason::InvalidLength],
    'BG: 13 digits, wrong 13th digit (13-digit check clause)' => [BgVat::class, '7000000070004', GenericInvalidReason::InvalidLength],
    // Digits 9-12 of this 12-digit value imply a 13th digit of 0, so only the width
    // clause keeps it out (a missing 13th digit must not read as that 0).
    'BG: 12 digits (width clause)' => [BgVat::class, '700000007006', GenericInvalidReason::InvalidLength],
    'BG: 14 digits (width clause)' => [BgVat::class, '70000000700030', GenericInvalidReason::InvalidLength],
    // AO § 139c(5a) and WIdV § 1(5) start the Unterscheidungsmerkmal at 00001.
    'DE: Unterscheidungsmerkmal 00000 (from-00001 clause)' => [DeVat::class, 'DE13579246000000', GenericInvalidReason::InvalidLength],
    'DE: core fails MOD 11,10 (core clause)' => [DeVat::class, 'DE13579246100001', GenericInvalidReason::InvalidLength],
    'DE: four-digit Unterscheidungsmerkmal (width clause)' => [DeVat::class, 'DE1357924600001', GenericInvalidReason::InvalidLength],
    'DE: six-digit Unterscheidungsmerkmal (width clause)' => [DeVat::class, 'DE135792460000001', GenericInvalidReason::InvalidLength],
    'LU: month 13 (MM 00..12 clause)' => [LuMatricule::class, '19751315018', GenericInvalidReason::InvalidLength],
    'LU: day 32 (JJ 00..31 clause)' => [LuMatricule::class, '19750632001', GenericInvalidReason::InvalidLength],
    'LU: check digit in neither series (check clause)' => [LuMatricule::class, '19750615028', GenericInvalidReason::InvalidLength],
    // A valid legal-person matricule: legal form 20 sits where a natural person's
    // month would, so it is never the natural-person form (one identifier's rule
    // must not claim another's value).
    'LU: a valid legal-person matricule (MM 00..12 clause)' => [LuMatricule::class, '20242000014', GenericInvalidReason::InvalidLength],
    // The first eleven digits are a well-formed historical matricule; only the
    // width clause keeps the twelve-digit value out.
    'LU: 12 digits (width clause)' => [LuMatricule::class, '197506150180', GenericInvalidReason::InvalidLength],
    // Ten digits whose series-1 check would be 0: a missing 11th digit must not read as it.
    'LU: 10 digits (width clause)' => [LuMatricule::class, '1983090902', GenericInvalidReason::InvalidLength],
    // The registry's former example: Latin letters, and C has no Greek homograph.
    'GR: ABC + ΑΦΜ in Latin letters (alphabet clause)' => [GrAmka::class, 'ABC123456783', GenericInvalidReason::InvalidFormat],
    // Latin homographs of permitted letters: no source says the number is keyed so.
    'GR: Latin A B K for Greek Α Β Κ (alphabet clause)' => [GrAmka::class, 'ABK123456783', GenericInvalidReason::InvalidFormat],
    'GR: Greek Γ, which has no Latin homograph (alphabet clause)' => [GrAmka::class, "\u{0391}\u{0392}\u{0393}123456783", GenericInvalidReason::InvalidFormat],
    'GR: lower-case αβκ (capitals clause)' => [GrAmka::class, "\u{03B1}\u{03B2}\u{03BA}123456783", GenericInvalidReason::InvalidFormat],
    'GR: a digit in third place (third-is-a-letter clause)' => [GrAmka::class, "\u{0391}\u{0392}1123456783", GenericInvalidReason::InvalidFormat],
    'GR: ΑΦΜ check fails (ΑΦΜ clause)' => [GrAmka::class, "\u{0391}\u{0392}\u{039A}123456784", GenericInvalidReason::InvalidFormat],
    // An eight-digit tail that GR\\Vat would left-pad into a valid ΑΦΜ.
    'GR: eight-digit ΑΦΜ part (width clause)' => [GrAmka::class, "\u{0391}\u{0392}\u{039A}12345670", GenericInvalidReason::InvalidFormat],
    'GR: a bare 9-digit ΑΦΜ, no prefix (prefix clause)' => [GrAmka::class, '123456783', GenericInvalidReason::InvalidLength],
    // An all-digit middle is ES\\Vat's own K/L/M form, checked by mod 23 — never this class.
    'ES: all-digit K middle, wrong control (letter-in-middle clause)' => [EsVat::class, 'K1234567A', GenericInvalidReason::InvalidChecksum],
    'ES: a digit as the last character (alphabetic check-character clause)' => [EsVat::class, 'K1A234567', GenericInvalidReason::InvalidFormat],
    'ES: NIE initial X with a letter in the middle (K/L/M clause)' => [EsVat::class, 'X1A23456B', GenericInvalidReason::InvalidFormat],
    'ES: CIF initial A with a letter in the middle (K/L/M clause)' => [EsVat::class, 'A1B23456C', GenericInvalidReason::InvalidFormat],
    'ES: eight characters (width clause)' => [EsVat::class, 'K1A2345X', GenericInvalidReason::InvalidLength],
]);

/*
 * ---------------------------------------------------------------------------
 * EXTENSION-UPPER + DIFFERENT IDENTIFIER + COHERENCE — every matcher is invoked.
 *
 * The prior gate (above) asserted only is_callable + class_exists and NEVER
 * invoked a matcher: the whole suite fed the five matchers six values, all
 * positive, so a matcher returning true for every string, one claiming a clause
 * it never implements, or one claiming a different identifier's value all passed
 * green — which is why the CZ 114.7× and XI 49.8× over-claims shipped. These
 * tests INVOKE every matcher with a positive that must be claimed, a negative per
 * implemented clause that must NOT be claimed, a different identifier's value, and
 * a separator sweep proving classify() agrees with the type's own check(). All
 * vectors are synthetic, built from each authority's published shape (no real
 * personal number — Privacy and disclosure).
 * ---------------------------------------------------------------------------
 */

$gapIdOf = static fn (?array $entry): ?string => $entry === null ? null : $entry['id'];

it('claims each genuine instance as exactly its own gap id (EXTENSION-LOWER)', function (string $type, string $value, string $id) use ($gapIdOf): void {
    expect($gapIdOf(UnsupportedIdentifiers::classify($type, $value)))->toBe($id);
})->with([
    'CZ EČP 10-digit (day+40, serial ≥6000, real date)' => [CzRc::class, '8401456008', 'cz-ecp'],
    'CZ EČP 9-digit (serial ≥600)' => [CzRc::class, '500145608', 'cz-ecp'],
    'LT ILTU (leading 9)' => [AsmensKodas::class, '90001010005', 'lt-iltu'],
    'HU full adószám (valid törzsszám core)' => [HuVat::class, '10000001242', 'hu-adoszam-full'],
    'XI VAT (valid GB mod-97 body)' => [EuVat::class, 'XI123456782', 'xi-vat'],
    'XI VAT 12-digit branch form' => [EuVat::class, 'XI123456782000', 'xi-vat'],
    'EU OSS (EU + 9 digits)' => [EuVat::class, 'EU826672287', 'eu-oss-vat'],
    'EU IOSS (IM + 10 digits)' => [EuVat::class, 'IM3721234567', 'eu-ioss-vat'],
    'EU IOSS intermediary (IN + 10 digits)' => [EuVat::class, 'IN5280012345', 'eu-ioss-intermediary'],
    'BE establishment unit (leading 8)' => [BeVat::class, '8123456723', 'be-establishment-unit'],
    'BG 13-digit ЕИК (branch or subdivision)' => [BgVat::class, '7000000070003', 'bg-eik-13'],
    'DE W-IdNr (core + 00001)' => [DeVat::class, 'DE13579246000001', 'de-widnr'],
    'LU historical matricule (series 1)' => [LuMatricule::class, '19750615018', 'lu-historical-matricule'],
    'GR Προσωπικός Αριθμός (ΑΒΚ + ΑΦΜ)' => [GrAmka::class, "\u{0391}\u{0392}\u{039A}123456783", 'gr-personal-number'],
    'ES K/L/M NIF with a letter in the middle' => [EsVat::class, 'K1A23456X', 'es-klm-nif'],
    'DE Rentenversicherungsnummer (VKVV § 2)' => [DeIdNr::class, '15231158K278', 'de-versicherungsnummer'],
    'DK X-eCPR specimen' => [DkCpr::class, '0203291WQ3', 'dk-ecpr'],
    'FI electronic identification number (mod 31)' => [FiHetu::class, '12345678N', 'fi-satu'],
    'HU TAJ number (CDV)' => [HuAdoazonosito::class, '123456788', 'hu-taj'],
    'HU személyi azonosító (part I)' => [HuAdoazonosito::class, '75001010016', 'hu-szemelyi-azonosito'],
    'HU személyi azonosító (part II)' => [HuAdoazonosito::class, '40503150126', 'hu-szemelyi-azonosito'],
    'NL A-nummer' => [NlBsn::class, '9490962910', 'nl-a-nummer'],
    'PT Cartão de Cidadão document number (AMA specimen)' => [PtVat::class, '000000000ZZ4', 'pt-cc-document-number'],
    'EU cross-border SME EX number (valid DE VAT + EX)' => [EuVat::class, 'DE135792460EX', 'eu-sme-ex-number'],
    'GB thirteen-digit UTR with a lowercase boundary marker' => [\Stdnum\GB\Utr::class, 'k2234567890123', 'gb-utr-long-presentation'],
]);

it('does not claim a value that violates an implemented clause (EXTENSION-UPPER)', function (string $type, string $value): void {
    // Each value violates ONE clause the matcher's reason cites and the matcher
    // implements, so a matcher that dropped the clause would wrongly claim it.
    // This is the half the old gate lacked entirely.
    expect(UnsupportedIdentifiers::classify($type, $value))->toBeNull();
})->with([
    'CZ 10-digit serial <6000 (endings clause)' => [CzRc::class, '8401451234'],
    'CZ 9-digit serial <600 (endings clause)' => [CzRc::class, '840145123'],
    'CZ decoded month invalid, 99→29' => [CzRc::class, '1199456000'],
    'CZ impossible de-offset date, Feb 31' => [CzRc::class, '8402716008'],
    'CZ day field <41, not day+40' => [CzRc::class, '8401406008'],
    'XI fails GB mod-97 body check' => [EuVat::class, 'XI123456789'],
    'EU wrong width (8 digits)' => [EuVat::class, 'EU12345678'],
    'HU invalid törzsszám core' => [HuVat::class, '12345678999'],
]);

it('never claims a valid value of a different identifier', function () use ($gapIdOf): void {
    // A matcher must not run over a different identifier — the failure where
    // identifier A's rule claims identifier B. Each type's own valid value, and a
    // foreign identifier's valid value, must be refused by the matcher.
    expect(UnsupportedIdentifiers::classify(CzRc::class, '7103194175'))->toBeNull()          // a valid Czech RČ
        ->and(UnsupportedIdentifiers::classify(AsmensKodas::class, '33309240064'))->toBeNull() // a valid asmens kodas
        ->and(UnsupportedIdentifiers::classify(HuVat::class, '10000001'))->toBeNull()          // a valid 8-digit HU VAT
        ->and(UnsupportedIdentifiers::classify(HuVat::class, '44051446707'))->toBeNull();       // a valid 11-digit PL PESEL

    // The XI and EU matchers share relatedType EU\Vat; each claims only its own
    // shape, never the other's.
    expect($gapIdOf(UnsupportedIdentifiers::classify(EuVat::class, 'EU826672287')))->toBe('eu-oss-vat')
        ->and($gapIdOf(UnsupportedIdentifiers::classify(EuVat::class, 'XI123456782')))->toBe('xi-vat');
});

it('agrees with the type check() across a separator sweep (COHERENCE)', function (string $type, string $base, int $at): void {
    // classify() and the type's own check() must return the same in/out verdict
    // for every separator, not only for an already-normalised string. Each matcher
    // now normalises exactly like its type; reverting any to its old separator set
    // makes one variant diverge.
    $variants = [$base];
    foreach (VatSeparators::characters() as $sep) {
        $variants[] = substr($base, 0, $at).$sep.substr($base, $at);
    }

    foreach ($variants as $v) {
        $classified = UnsupportedIdentifiers::classify($type, $v) !== null;
        $inClassViaCheck = $type::check($v) === GenericInvalidReason::UnsupportedIdentifierClass;

        expect($classified)->toBe(
            $inClassViaCheck,
            sprintf('classify()/check() disagree on "%s" for %s', $v, $type),
        );
    }
})->with([
    'LT (whitespace only)' => [AsmensKodas::class, '90001010005', 4],
    'HU (VatSeparators)' => [HuVat::class, '10000001242', 4],
    'XI (VatSeparators)' => [EuVat::class, 'XI123456782', 5],
    'EU (VatSeparators)' => [EuVat::class, 'EU826672287', 5],
    'CZ (space and slash)' => [CzRc::class, '8401456008', 4],
    'EU IOSS (VatSeparators)' => [EuVat::class, 'IM3721234567', 5],
    'EU IOSS intermediary (VatSeparators)' => [EuVat::class, 'IN5280012345', 5],
    'BE establishment unit (VatSeparators, BE prefix)' => [BeVat::class, 'BE2000000042', 6],
    'BG 13-digit ЕИК (VatSeparators, BG prefix)' => [BgVat::class, 'BG7000000070087', 5],
    'DE W-IdNr (VatSeparators, before the Unterscheidungsmerkmal)' => [DeVat::class, 'DE13579246000001', 11],
    'LU historical matricule (whitespace and hyphen only)' => [LuMatricule::class, '19750615018', 4],
    // Byte offset 6 = after the three two-byte Greek letters.
    'GR Προσωπικός Αριθμός (whitespace and hyphen only)' => [GrAmka::class, "\u{0391}\u{0392}\u{039A}123456783", 6],
    'ES K/L/M NIF (VatSeparators, ES prefix)' => [EsVat::class, 'ESK1A23456X', 4],
    'DE Rentenversicherungsnummer (whitespace, - . / ,)' => [DeIdNr::class, '15231158K278', 8],
    'DK eCPR (whitespace and hyphen only)' => [DkCpr::class, '0203291WQ3', 6],
    'FI electronic identification number (whitespace only)' => [FiHetu::class, '12345678N', 4],
    'HU TAJ number (whitespace and hyphen only)' => [HuAdoazonosito::class, '123456788', 3],
    'HU személyi azonosító (whitespace and hyphen only)' => [HuAdoazonosito::class, '75001010016', 1],
    'NL A-nummer (whitespace, dot and hyphen)' => [NlBsn::class, '9490962910', 4],
    'PT Cartão de Cidadão document number (VatSeparators, PT prefix)' => [PtVat::class, 'PT000000000ZZ4', 11],
    'EU cross-border SME EX number (VatSeparators, before EX)' => [EuVat::class, 'DE135792460EX', 11],
]);

it('recognises a neighbouring identifier exactly when its own validator accepts it', function (): void {
    $alphabet = str_split('0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ');
    $reports = static fn (string $type, string $value): bool => $type::check($value) === GenericInvalidReason::UnsupportedIdentifierClass;
    $counts = ['DE' => 0, 'PT' => 0, 'XI' => 0];

    // Every area number with every check digit.
    foreach (range(0, 999) as $n) {
        $value = sprintf('%02d231158K27%d', intdiv($n, 10), $n % 10);
        expect($reports(DeIdNr::class, $value))->toBe(DeSvnr::isValid($value), $value);
        $counts['DE'] += (int) DeSvnr::isValid($value);
    }

    // Every single-character change to the published specimen.
    foreach (range(0, 11) as $position) {
        foreach ($alphabet as $character) {
            $value = substr_replace('000000000ZZ4', $character, $position, 1);
            expect($reports(PtVat::class, $value))->toBe(CitizenCard::isValid($value), $value);
            $counts['PT'] += (int) CitizenCard::isValid($value);
        }
    }

    // Northern Ireland uses the GB control under its own prefix.
    foreach (range(0, 99) as $control) {
        $body = sprintf('1234567%02d', $control);
        expect($reports(EuVat::class, 'XI'.$body))->toBe(GbVat::isValid('GB'.$body), $body);
        $counts['XI'] += (int) GbVat::isValid('GB'.$body);
    }

    // 54 permitted areas with one check digit each. The specimen once per position,
    // plus nine version characters that weigh the same as its Z. One control from each
    // of HMRC's two formulas.
    expect($counts)->toBe(['DE' => 54, 'PT' => 21, 'XI' => 2]);
});

it('declares the EORI number without a matcher, as a reused VAT number is the VAT number', function (): void {
    // Implementing Regulation (EU) 2015/2447, Annex 12-01: a country code and up to 15
    // alphanumeric characters, built as each Member State decides (row eu-eori,
    // EU VAT). Belgium builds it from the enterprise number, so the EORI string is a
    // valid VAT number; any EORI matcher would claim valid values or typos.
    $rows = array_column(UnsupportedIdentifiers::all(), null, 'id');

    expect($rows)->toHaveKey('eu-eori')
        ->and(isset($rows['eu-eori']['matches']))->toBeFalse()
        ->and(EuVat::check('BE0700000005'))->toBeNull()
        ->and(EuVat::check('DE123456789012345'))->toBe(GenericInvalidReason::InvalidLength);
});

it('declares the REGON without a matcher, as only its length is published as text', function (): void {
    // Rozporządzenie RM z 30.11.2015, § 12 ust. 3 and 8: nine digits, or fourteen for a
    // local unit, the last a check digit whose computation no GUS text publishes (row
    // pl-regon, PL VAT (NIP)). Width alone cannot tell a REGON from a NIP that lost a digit,
    // so PL\Vat keeps its ordinary reason.
    $rows = array_column(UnsupportedIdentifiers::all(), null, 'id');

    expect($rows)->toHaveKey('pl-regon')
        ->and(isset($rows['pl-regon']['matches']))->toBeFalse()
        ->and(PlVat::check('123456785'))->toBe(GenericInvalidReason::InvalidLength)
        ->and(PlVat::check('12345678500010'))->toBe(GenericInvalidReason::InvalidLength);
});

it('builds the gap table once, so a refusal does not rebuild and re-sort it', function (): void {
    // classify() runs on every validator's refusal path and reads all(). Rebuilt on
    // each call -- every entry, its matcher closures and the sort -- the 54-entry
    // table made a refusal that reaches it about nine times slower than the 19-entry
    // one did. The same closure instances on a second call show it was built once.
    expect(UnsupportedIdentifiers::all())->toBe(UnsupportedIdentifiers::all());
});

it('does not build the gap table to accept a value', function (): void {
    $table = new ReflectionProperty(UnsupportedIdentifiers::class, 'entries');
    $now = new DateTimeImmutable('2026-06-15');
    $readers = [];

    foreach (Registry::all() as $entry) {
        if (! is_subclass_of($entry['class'], Fakeable::class)) {
            continue;
        }
        $entry['class']::fake(seed: 42, now: $now);
        if ($table->getValue() !== null) {
            $readers[] = $entry['id'];
            $table->setValue(null, null);
        }
    }

    expect($readers)->toBe([]);
});
