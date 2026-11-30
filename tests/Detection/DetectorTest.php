<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\CZ\Rc as CzechRc;
use Stdnum\CZ\Vat as CzechVat;
use Stdnum\DE\Vat as GermanVat;
use Stdnum\Detection\Candidate;
use Stdnum\Detection\Detector;
use Stdnum\Detection\Scope;
use Stdnum\EU\Vat as EuVat;
use Stdnum\Iso;
use Stdnum\IT\CodiceFiscale\CodiceFiscale;
use Stdnum\IT\PartitaIva\PartitaIva;
use Stdnum\Kind;
use Stdnum\LT\Vat as LithuanianVat;
use Stdnum\PL\Pesel\Pesel;
use Stdnum\PT\Vat as PortugueseVat;
use Stdnum\Region;
use Stdnum\Registry\Registry;
use Stdnum\SK\Rc as SlovakRc;
use Stdnum\Stdnum;

/*
 * Constructed, synthetic vectors (no real numbers):
 *  - COLLISION: a valid PESEL (dob 1941-08-02, unambiguously past) whose 11
 *    digits also pass Luhn, so it is simultaneously a valid Partita IVA.
 *  - CF: a constructed Codice Fiscale (name codes XQZ/KWY, Milan, 1991-04-08).
 */
const COLLISION = '41080208386';
const CF = 'XQZKWY91D08F205J';

it('detects the 11-digit collision as BOTH PESEL and Partita IVA, ranked PESEL first', function (): void {
    $result = Stdnum::detect(COLLISION, Scope::region(Region::EU));

    $ids = array_map(static fn ($c): string => $c->id, $result->all());

    // Both present; PESEL (checksum + embedded date) outranks Partita IVA (Luhn).
    expect($ids)->toBe([Pesel::class, PartitaIva::class])
        ->and($result->best()?->id)->toBe(Pesel::class)
        ->and($result->count())->toBe(2);

    [$pesel, $iva] = $result->all();
    expect($pesel->confidence())->toBeGreaterThan($iva->confidence())
        ->and($pesel->confidence())->toBe(2)
        ->and($iva->confidence())->toBe(1)
        // The parsed value object comes along for the ride.
        ->and($pesel->parsed)->toBeInstanceOf(Pesel::class)
        ->and($pesel->parsed?->value())->toBe(COLLISION);
});

it('returns null from best() for a genuine same-depth tie, exposing the equivalence class', function (): void {
    // 7103194175 is a valid rodné číslo under BOTH the Czech and Slovak statutes,
    // each corroborating checksum + embedded date (depth 2). It is ALSO a valid
    // CZ\Vat, but the DIČ national number IS that same RČ, so
    // detection collapses CZ\Vat into CZ\Rc rather than counting one number twice —
    // the merged CZ\Rc carries the vat facet too. What remains is the genuine
    // CROSS-jurisdiction tie CZ\Rc ↔ SK\Rc: two countries' birth-number schemes both
    // claim the string, so the lexical ordering is display only, never a country
    // inference, and best() refuses to invent a winner.
    $result = Stdnum::detect('7103194175', Scope::region(Region::EU));

    expect($result->isAmbiguous())->toBeTrue()
        ->and($result->best())->toBeNull()
        ->and(array_map(static fn ($c): string => $c->id, $result->top()))
        ->toBe([CzechRc::class, SlovakRc::class]); // stable display order within the tie

    // Every tied candidate carries depth 2; a caller applies their own prior. The
    // surviving CZ\Rc advertises the collapsed VAT-view's facet as well.
    foreach ($result->top() as $candidate) {
        expect($candidate->confidence())->toBe(2);
    }
    $czech = $result->top()[0];
    expect($czech->id)->toBe(CzechRc::class)
        ->and($czech->kinds)->toContain(Kind::Vat);
});

it('collapses a same-identifier VAT-view into the base personal number it duplicates', function (string $value, string $iso, string $base, string $view, array $other = []): void {
    // A natural person's VAT number IS their personal/tax number, byte-for-byte, so
    // the two candidates are one identification. The VAT-view collapses into the base
    // and the survivor advertises both facet sets. An independent lower-ranked
    // candidate can still match the same digits, such as the Bulgarian ЛНЧ.
    $result = Stdnum::detect($value, Scope::country(Iso::from($iso)));
    $ids = array_map(static fn (Candidate $c): string => $c->id, $result->all());

    expect($result->count())->toBe(1 + count($other))
        ->and($ids)->toBe([$base, ...$other])
        ->and($ids)->not->toContain($view)     // the VAT-view is collapsed away
        ->and($result->isAmbiguous())->toBeFalse()
        ->and($result->best()?->id)->toBe($base)
        ->and($result->best()?->kinds)->toContain(Kind::Vat)     // both facet sets carried
        ->and($result->best()?->kinds)->toContain(Kind::Person);
})->with([
    'ES: NIF (VAT) is the DNI number'          => ['12345678Z', 'ES', \Stdnum\ES\Dni::class, \Stdnum\ES\Vat::class],
    'CZ: DIČ is the rodné číslo'               => ['7103194175', 'CZ', CzechRc::class, CzechVat::class],
    'BG: physical-person VAT is the ЕГН'       => ['4723222502', 'BG', \Stdnum\BG\Egn::class, \Stdnum\BG\Vat::class, [\Stdnum\BG\Pnf::class]],
    'LV: personal PVN is the personas kods'    => ['35211899823', 'LV', \Stdnum\LV\PersonasKods::class, \Stdnum\LV\Vat::class],
]);

it('keeps a distinct-identifier collision as two tie-honest candidates, never a false collapse', function (string $value, string $iso, string $base, string $view): void {
    // SK\Rc/SK\Vat and SE\Personnummer/SE\Vat share a surface but are DISTINCT
    // registrations (the provenance says so — no identity claim), so both candidates
    // stand. best() is honest: the deeper birth-number reading genuinely dominates
    // the shallower VAT reading here (strictly greater depth, not a lexical toss-up),
    // and IE — where the provenance does NOT establish identity — is a declared null
    // tie rather than a guessed winner.
    $result = Stdnum::detect($value, Scope::country(Iso::from($iso)));
    $ids = array_map(static fn (Candidate $c): string => $c->id, $result->all());

    expect($ids)->toContain($base)
        ->and($ids)->toContain($view)          // NOT collapsed
        ->and($result->count())->toBe(2);

    // Tie-honest: either a strict-depth winner or a declared null tie — never a
    // lexical coin-flip between equal-depth candidates.
    if ($result->best() !== null) {
        [$top, $second] = $result->all();
        expect($top->confidence())->toBeGreaterThan($second->confidence());
    }
})->with([
    // 199812129501 is Skatteverket's own published open test personnummer (blocked
    // from real assignment); 195001610301 is algorithm-constructed synthetic (a
    // samordningsnummer whose first 10 digits are Luhn-valid and whose last two are
    // "01", so SE\Vat misreads it as an organisationsnummer) — no real number.
    'SK: RČ vs IČ DPH (distinct)'                => ['8460200034', 'SK', SlovakRc::class, \Stdnum\SK\Vat::class],
    'SE: personnummer vs momsnr (misparse)'      => ['199812129501', 'SE', \Stdnum\SE\Personnummer::class, \Stdnum\SE\Vat::class],
    'SE: samordningsnummer vs momsnr'            => ['195001610301', 'SE', \Stdnum\SE\Samordningsnummer::class, \Stdnum\SE\Vat::class],
    'IE: PPSN vs VAT (provenance undetermined)'  => ['6238994G', 'IE', \Stdnum\IE\Pps::class, \Stdnum\IE\Vat::class],
]);

it('declares the IE PPSN/VAT collision a tie rather than guessing a primary (explicit detection scope)', function (): void {
    // Ireland's sole-trader VAT reference and the PPSN share format AND the mod-23
    // check letter, but the repository's provenance does not state they are one
    // number. Collapsing would require inventing a primary, so the honest, DECLARED
    // outcome is the tie: two candidates, best() null.
    $result = Stdnum::detect('6238994G', Scope::country(Iso::IE));

    expect($result->count())->toBe(2)
        ->and($result->isAmbiguous())->toBeTrue()
        ->and($result->best())->toBeNull();
});

it('collapses the EU VAT dispatcher into its national delegate rather than tying', function (): void {
    // DE891132456 validates as both DE\Vat (the national) and EU\Vat (the
    // dispatcher facade that *delegates to* DE\Vat). They are one identification,
    // not two — keeping both manufactured a same-depth tie that nulled best().
    // The facade is dropped when its delegate also matched; the specific national
    // survives and best() resolves it.
    $result = Stdnum::detect('DE891132456', Scope::kind(Kind::Vat));

    expect($result->isAmbiguous())->toBeFalse()
        ->and($result->best()?->id)->toBe(GermanVat::class)
        ->and(array_map(static fn ($c): string => $c->id, $result->all()))
        ->not->toContain(EuVat::class);
});

it('keeps the EU VAT dispatcher when its delegate is out of scope', function (): void {
    // Scoped to the EU dispatcher's own country only, the national DE\Vat is not a
    // candidate, so there is nothing to collapse into — the facade stands and
    // best() returns it (the collapse triggers only when the delegate also matched).
    $result = Stdnum::detect('DE891132456', Scope::country(Iso::EU));

    expect($result->best()?->id)->toBe(EuVat::class);
});

it('keeps independent identifiers when a prefix resolves the national VAT candidate', function (): void {
    $candidates = Stdnum::detect('DE605992674', Scope::everything());

    expect(array_column($candidates->all(), 'id'))->toContain(
        GermanVat::class,
        \Stdnum\DE\WIdNr::class,
        \Stdnum\EU\Eori::class,
    );
});

it('continues a tax search after a residence card fails the requested facet', function (): void {
    $candidates = Stdnum::detect('1234567A', Scope::kind(Kind::Tax));
    $types = array_column($candidates->all(), 'id');

    expect($types)->not->toContain(\Stdnum\MT\IdentityCard::class)
        ->and($types)->toContain(\Stdnum\PY\Ruc::class);
});

it('preserves the full facet set and records which facet the scope matched', function (): void {
    // The Portuguese VAT (NIF) is a tri-facet type: its primary/display kind is
    // `vat`, but it also serves as the person and tax identifier. A match found
    // under a person or tax query must say so — not report the bare primary `vat`.
    foreach ([Kind::Person, Kind::Tax] as $facet) {
        $match = null;
        foreach (Stdnum::detect('123456789', Scope::kind($facet)) as $candidate) {
            if ($candidate->id === PortugueseVat::class) {
                $match = $candidate;
            }
        }

        expect($match)->not->toBeNull()
            ->and($match?->kind)->toBe(Kind::Vat)               // primary/display, unchanged
            ->and($match?->matchedFacet)->toBe($facet)          // which facet answered the query
            ->and($match?->kinds)->toBe([Kind::Vat, Kind::Person, Kind::Tax])
            ->and($match?->hasKind($facet))->toBeTrue();
    }

    // A non-facet scope (country) records no matched facet.
    $countryMatch = null;
    foreach (Stdnum::detect('123456789', Scope::country(Iso::PT)) as $candidate) {
        if ($candidate->id === PortugueseVat::class) {
            $countryMatch = $candidate;
        }
    }
    expect($countryMatch?->matchedFacet)->toBeNull();
});

it('returns a single candidate for a clean 16-char Codice Fiscale', function (): void {
    // 11-digit and 13-digit types are excluded by their own length checks.
    $result = Stdnum::detect(CF, Scope::everything());

    expect($result->count())->toBe(1)
        ->and($result->best()?->id)->toBe(CodiceFiscale::class)
        ->and($result->best()?->confidence())->toBe(3);
});

it('narrows by scope — the same collision yields different candidates', function (): void {
    $ids = static fn (Scope $s): array => array_map(
        static fn ($c): string => $c->id,
        Stdnum::detect(COLLISION, $s)->all(),
    );

    // country(IT): only CF + Partita IVA considered — PESEL (PL) never appears.
    expect($ids(Scope::country(Iso::IT)))->toBe([PartitaIva::class]);

    // kind(Person): Partita IVA (Vat) is excluded even though the digits pass Luhn.
    expect($ids(Scope::kind(Kind::Person)))->toBe([Pesel::class, \Stdnum\BO\Ci::class, \Stdnum\BR\Nis::class, \Stdnum\CO\Nit::class, \Stdnum\CR\Dimex::class, \Stdnum\CU\Ni::class, \Stdnum\DO\Cedula::class, \Stdnum\GE\Nid::class, \Stdnum\GT\Nit::class, \Stdnum\LI\Peid::class, \Stdnum\MX\Passport::class, \Stdnum\NG\Nin::class, \Stdnum\PY\Cedula::class]);

    // region(EU): both in scope → both match.
    expect($ids(Scope::region(Region::EU)))->toBe([Pesel::class, PartitaIva::class]);

    // of(Vat, EU): only Partita IVA.
    expect($ids(Scope::of(Kind::Vat, Region::EU)))->toBe([PartitaIva::class]);
});

it('collapses a prefixed EU-VAT string into its national node', function (string $input, string $national): void {
    $result = Stdnum::detect($input, Scope::kind(Kind::Vat));
    $ids = array_map(static fn ($c): string => $c->id, $result->all());

    // The country prefix makes the string an EU VAT, and the national validator
    // (which strips its own prefix) matches too — but the EU dispatcher merely
    // delegates to that national, so the two are one identification, not two. The
    // facade is collapsed into its delegate: the national survives, the dispatcher
    // does not appear, and best() resolves the national instead of a fake tie.
    expect($ids)->toContain($national)
        ->and($ids)->not->toContain(EuVat::class)
        ->and($result->best()?->id)->toBe($national);
})->with([
    'DE' => ['DE135792460', GermanVat::class],
    'IT' => ['IT70000000011', PartitaIva::class],
]);

it('does not treat a bare national number as an EU VAT (prefix required)', function (): void {
    // "135792460" is a valid German number but carries no country prefix, so
    // the EU dispatcher must not claim it — only the national validator does.
    $ids = array_map(
        static fn ($c): string => $c->id,
        Stdnum::detect('135792460', Scope::kind(Kind::Vat))->all(),
    );

    expect($ids)->toContain(GermanVat::class)
        ->and($ids)->not->toContain(EuVat::class);
});

it('reports branch-level corroboration: the CZ structure-only leading-6 form credits no checksum', function (): void {
    // 610002960 is a nine-digit leading-6 DIČ accepted on structure ALONE — its
    // special check digit is unsourced, so no checksum is enforced (CZ VAT).
    // Month 00 makes it NOT a valid RČ (so CZ\Rc does not also match and outrank
    // it), isolating the leading-6 VAT form. Detection must not over-credit it with
    // a Checksum corroboration it never validated.
    $best = Stdnum::detect('610002960', Scope::country(Iso::CZ))->best();

    expect($best?->id)->toBe(CzechVat::class)
        ->and($best?->corroborations)->toBe([])
        ->and($best?->corroborations)->not->toContain(Corroboration::Checksum)
        ->and($best?->confidence())->toBe(0);
});

it('a checksum-bearing CZ form still corroborates its checksum (unchanged)', function (): void {
    // 81716753 is an 8-digit IČO whose weighted mod-11 check digit IS enforced,
    // so its branch corroborates the checksum, matching the class-level surface.
    $best = Stdnum::detect('81716753', Scope::country(Iso::CZ))->best();

    expect($best?->id)->toBe(CzechVat::class)
        ->and($best?->corroborations)->toBe([Corroboration::Checksum])
        ->and($best?->confidence())->toBe(1);
});

it('does not confidently name a cross-jurisdiction winner under everything()', function (string $value, string $originName): void {
    // Greater structural depth in another jurisdiction cannot identify the issuer.
    $broad = Stdnum::detect($value, Scope::everything());

    expect($broad->best())->toBeNull("everything()->best() must not name a foreign type for {$value} ({$originName})")
        ->and($broad->isAmbiguous())->toBeTrue()
        ->and($broad->count())->toBeGreaterThan(1);

    // The suppression is a property of the broad scan alone: a deliberate national
    // scope still ranks and resolves the value to the type that jurisdiction issues.
    $home = Stdnum::detect($value, Scope::country(Iso::AT));
    expect($home->best()?->iso)->toBe(Iso::AT);
})->with([
    // Both AT SVNRs carry an ARTIFICIAL date portion (day 65 / day 99), which the
    // authority deliberately assigns and AT\Vnr does not validate (AT Versicherungsnummer) — so
    // they are unambiguously synthetic, not a real person's number. Each also
    // validates as a deeper foreign type (checksum + embedded date).
    'AT SVNR read as SE coordination number' => ['1008650192', 'AT\\Vnr'],
    'AT SVNR read as HU tax id' => ['8000990709', 'AT\\Vnr'],
]);

it('flags everything() matches as a low-confidence broad scan', function (): void {
    $broad = Stdnum::detect(COLLISION, Scope::everything());
    expect($broad->count())->toBe(20)
        ->and(array_column($broad->all(), 'id'))->toContain(\Stdnum\AR\Cuit::class, \Stdnum\BR\Nis::class, \Stdnum\CO\Nit::class, \Stdnum\GE\Nid::class, \Stdnum\Global\Imsi::class, \Stdnum\NG\Nin::class, \Stdnum\NG\Rc::class);
    foreach ($broad as $candidate) {
        expect($candidate->broadScan)->toBeTrue();
    }

    // A named scope is not a broad scan.
    foreach (Stdnum::detect(COLLISION, Scope::region(Region::EU)) as $candidate) {
        expect($candidate->broadScan)->toBeFalse();
    }
});

it('returns an empty CandidateList for garbage', function (string $garbage): void {
    $result = Stdnum::detect($garbage, Scope::everything());

    expect($result->isEmpty())->toBeTrue()
        ->and($result->best())->toBeNull()
        ->and($result->count())->toBe(0);
})->with([
    'unsupported short punctuation' => ['1!'],
    'letters' => ['notanumber'],
    'empty' => [''],
    'numeric with invalid terminal punctuation' => ['9999999999999999999!'],
]);

it('requires a Scope at the type level — a scopeless detect() is a type error', function (): void {
    // Not a runtime default: the second parameter is a required, typed Scope, so
    // `Stdnum::detect($v)` is an ArgumentCountError and a static-analysis error.
    // The third parameter is the OPTIONAL, nullable reference instant — a clock seam
    // that must not weaken the required Scope.
    $params = (new ReflectionMethod(Stdnum::class, 'detect'))->getParameters();

    expect($params)->toHaveCount(3)
        ->and($params[1]->getName())->toBe('scope')
        ->and($params[1]->isOptional())->toBeFalse()
        ->and($params[1]->allowsNull())->toBeFalse()
        ->and((string) $params[1]->getType())->toBe(Scope::class)
        ->and($params[2]->getName())->toBe('now')
        ->and($params[2]->isOptional())->toBeTrue()
        ->and($params[2]->allowsNull())->toBeTrue()
        ->and((string) $params[2]->getType())->toBe('?DateTimeImmutable');
});

it('keeps every registered number type detectable (enumeration invariant)', function (): void {
    Registry::flush();

    foreach (Registry::all() as $entry) {
        expect(is_a($entry['class'], Detectable::class, true))
            ->toBeTrue("{$entry['class']} is registered but not Detectable");
    }
})->skip(fn (): bool => Registry::all() === [], 'no number types registered');

it('anchors to the country a successfully dispatched prefix names', function (string $value, string $expected): void {
    // Four live VIES-valid registrations returned best() = null because FR\Vat
    // consumed the LT/PT prefix as its own two-character alphanumeric key and the
    // nine digits behind it happened to be a Luhn-valid SIREN. Tie-honest best()
    // was right; candidate generation was wrong.
    $candidates = (new Detector())->detect($value, Scope::kind(Kind::Vat));

    expect($candidates->best()?->id)->toBe($expected)
        ->and(array_map(static fn (Candidate $c): string => $c->id, iterator_to_array($candidates)))->toBe([$expected]);
})->with([
    'LT107783219 — NORFOS MAŽMENA' => ['LT107783219', LithuanianVat::class],
    'LT212154314 — Telia Lietuva' => ['LT212154314', LithuanianVat::class],
    'LT582324414 — UAB EDVAIDAS' => ['LT582324414', LithuanianVat::class],
    'PT500100144 — JERONIMO MARTINS SGPS' => ['PT500100144', PortugueseVat::class],
]);

it('prunes nothing when no prefix was dispatched — a bare number keeps its genuine collisions', function (): void {
    // The anchor must not become a blanket de-duplicator. Stripped of its prefix,
    // the same Lithuanian body really is ambiguous, and saying so is correct.
    $candidates = (new Detector())->detect('107783219', Scope::kind(Kind::Vat));

    expect(array_map(static fn (Candidate $c): string => $c->id, iterator_to_array($candidates)))
        ->toContain(LithuanianVat::class)
        ->and(count(iterator_to_array($candidates)))->toBeGreaterThan(1)
        ->and($candidates->best())->toBeNull();
});

it('resolves the four class-wide facet defects: a kind query is answered about the value, not its family', function (string $value, Kind $facet, bool $expected, string $why): void {
    // Class-wide kinds were neither sound nor complete for a mixed family. The
    // registry now declares the MAXIMAL facet set and BranchFaceted narrows it per
    // value, so a scope query is answered about the value rather than the family.
    $matched = array_filter(
        iterator_to_array((new Detector())->detect($value, Scope::kind($facet))),
        static fn (Candidate $c): bool => $c->iso?->value === substr($why, 0, 2),
    );

    expect($matched !== [])->toBe($expected, $why);
})->with([
    'PT false positive: 500000000 is a Pessoa Coletiva, not a person' => ['500000000', Kind::Person, false, 'PT entity-range NIF must not be a Person candidate'],
    'PT must keep its natural persons: 111111110 is in the 1..4 range' => ['111111110', Kind::Person, true, 'PT natural-person NIF must still be a Person candidate'],
    'MT false positive: an A card is a residence permit, not a TIN' => ['1234567A', Kind::Tax, false, 'MT A-branch card must not be a Tax candidate'],
    'MT must keep its nationals: an M card IS the personal TIN' => ['1234567M', Kind::Tax, true, 'MT national card must still be a Tax candidate'],
    'ES false negative: K/L/M are NIFs de persona física' => ['K0000000T', Kind::Person, true, 'ES K/L/M NIF must be a Person candidate'],
    'ES must not gain company false positives: a CIF is not a person' => ['A58818501', Kind::Person, false, 'ES CIF must not be a Person candidate'],
    'CY false negative: an individual TIC produced no Person candidate' => ['00112233T', Kind::Person, true, 'CY individual-range TIC must be a Person candidate'],
    'ES Tax: a K/L/M NIF only ES\\Vat accepts is a Tax candidate' => ['K0000000T', Kind::Tax, true, 'ES K/L/M NIF must be a Tax candidate'],
    'SI Tax: the davčna številka is a Tax candidate' => ['15012557', Kind::Tax, true, 'SI davčna must be a Tax candidate'],
]);


it('detects numeric short company spelling only as the exact selected structural class without corroboration', function (): void {
    $matches = iterator_to_array(Stdnum::detect('1234', Scope::country(\Stdnum\Iso::GB)));
    expect($matches)->toHaveCount(1);
    $candidate = $matches[0];
    expect($candidate->id)->toBe(\Stdnum\GB\CompanyNumber::class)
        ->and($candidate->parsed::class)->toBe(\Stdnum\GB\CompanyNumber::class)
        ->and($candidate->parsed->compact())->toBe('00001234')
        ->and($candidate->corroborations)->toBe([])
        ->and($candidate->confidence())->toBe(0)
        ->and($candidate->broadScan)->toBeFalse();
});
