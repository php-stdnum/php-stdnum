<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AT\Vat as AustrianVat;
use Stdnum\BE\Vat as BelgianVat;
use Stdnum\BG\Vat as BulgarianVat;
use Stdnum\Contract\BranchCorroborated;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\CY\Vat as CypriotVat;
use Stdnum\CZ\Vat as CzechVat;
use Stdnum\DE\Vat as GermanVat;
use Stdnum\Detection\Scope;
use Stdnum\DK\Vat as DanishVat;
use Stdnum\EE\Vat as EstonianVat;
use Stdnum\ES\Vat as SpanishVat;
use Stdnum\EU\Vat as EuVat;
use Stdnum\FI\Vat as FinnishVat;
use Stdnum\FR\Vat as FrenchVat;
use Stdnum\GR\Vat as GreekVat;
use Stdnum\HR\Vat as CroatianVat;
use Stdnum\HU\Vat as HungarianVat;
use Stdnum\IE\Vat as IrishVat;
use Stdnum\IT\CodiceFiscale\CodiceFiscale;
use Stdnum\IT\PartitaIva\PartitaIva;
use Stdnum\Kind;
use Stdnum\LT\Vat as LithuanianVat;
use Stdnum\LU\Vat as LuxembourgVat;
use Stdnum\LV\Vat as LatvianVat;
use Stdnum\ME\Jmbg as MontenegrinJmbg;
use Stdnum\MK\Jmbg as MacedonianJmbg;
use Stdnum\MT\Vat as MalteseVat;
use Stdnum\NL\Vat as DutchVat;
use Stdnum\PL\Pesel\Pesel;
use Stdnum\PL\Vat as PolishVat;
use Stdnum\PT\Vat as PortugueseVat;
use Stdnum\RO\Cnp\Cnp;
use Stdnum\RO\Vat as RomanianVat;
use Stdnum\SE\Vat as SwedishVat;
use Stdnum\SI\Emso;
use Stdnum\SI\Vat as SlovenianVat;
use Stdnum\SK\Vat as SlovakVat;
use Stdnum\Stdnum;

it('makes every landed number type Detectable', function (string $class): void {
    expect(is_a($class, Detectable::class, true))->toBeTrue();
})->with([
    [Cnp::class],
    [Pesel::class],
    [CodiceFiscale::class],
    [PartitaIva::class],
    [GermanVat::class],
    [EuVat::class],
    [PolishVat::class],
    [DutchVat::class],
    [FrenchVat::class],
    [SpanishVat::class],
    [RomanianVat::class],
    [BelgianVat::class],
    [SwedishVat::class],
    [AustrianVat::class],
    [PortugueseVat::class],
    [FinnishVat::class],
    [DanishVat::class],
    [GreekVat::class],
    [IrishVat::class],
    [CzechVat::class],
    [HungarianVat::class],
    [SlovakVat::class],
    [SlovenianVat::class],
    [CroatianVat::class],
    [BulgarianVat::class],
    [EstonianVat::class],
    [MalteseVat::class],
    [CypriotVat::class],
    [LatvianVat::class],
    [LithuanianVat::class],
    [LuxembourgVat::class],
]);

it('declares each number type\'s real corroboration surface', function (string $class, array $expected): void {
    /** @var class-string<Detectable> $class */
    expect($class::corroboration())->toBe($expected);
})->with([
    'CNP — checksum + date + listed county' => [
        Cnp::class,
        [Corroboration::Checksum, Corroboration::EmbeddedDate, Corroboration::RegionTable],
    ],
    'CF — check char + date + Belfiore table' => [
        CodiceFiscale::class,
        [Corroboration::Checksum, Corroboration::EmbeddedDate, Corroboration::RegionTable],
    ],
    'PESEL — checksum + date' => [
        Pesel::class,
        [Corroboration::Checksum, Corroboration::EmbeddedDate],
    ],
    'Partita IVA — Luhn only' => [
        PartitaIva::class,
        [Corroboration::Checksum],
    ],
    'German VAT — ISO 7064 Mod 11,10 only' => [
        GermanVat::class,
        [Corroboration::Checksum],
    ],
    // The facade's MAXIMAL surface is the union of its delegates' maxima; some
    // delegates (CZ/BG/LV personal-code VAT forms) validate an embedded date, so the
    // static surface must carry EmbeddedDate too or the propagated per-value set
    // would exceed it. The per-value corroborations() still narrows
    // back to exactly what the routed national value cleared.
    'EU VAT — checksum + embedded date (union of the delegates it routes to)' => [
        EuVat::class,
        [Corroboration::Checksum, Corroboration::EmbeddedDate],
    ],
    'Polish VAT — weighted mod-11 checksum only' => [
        PolishVat::class,
        [Corroboration::Checksum],
    ],
    'Dutch VAT — elfproof / Mod 97,10 checksum only' => [
        DutchVat::class,
        [Corroboration::Checksum],
    ],
    'French VAT — SIREN Luhn + numeric mod-97 key only' => [
        FrenchVat::class,
        [Corroboration::Checksum],
    ],
    'Spanish VAT — mod-23 / Luhn control only' => [
        SpanishVat::class,
        [Corroboration::Checksum],
    ],
    'Romanian VAT — weighted mod-11 check digit only' => [
        RomanianVat::class,
        [Corroboration::Checksum],
    ],
    'Belgian VAT — mod-97 checksum only' => [
        BelgianVat::class,
        [Corroboration::Checksum],
    ],
    'Swedish VAT — Luhn checksum only' => [
        SwedishVat::class,
        [Corroboration::Checksum],
    ],
    'Austrian VAT — Luhn-residue check digit only' => [
        AustrianVat::class,
        [Corroboration::Checksum],
    ],
    'Portuguese VAT — weighted mod-11 check digit only' => [
        PortugueseVat::class,
        [Corroboration::Checksum],
    ],
    'Finnish VAT — weighted mod-11 checksum only' => [
        FinnishVat::class,
        [Corroboration::Checksum],
    ],
    'Danish VAT — weighted mod-11 checksum only' => [
        DanishVat::class,
        [Corroboration::Checksum],
    ],
    'Greek VAT — powers-of-two mod-11 checksum only' => [
        GreekVat::class,
        [Corroboration::Checksum],
    ],
    'Irish VAT — mod-23 check letter only' => [
        IrishVat::class,
        [Corroboration::Checksum],
    ],
    // MAXIMAL surface = union across branches: the IČO and 10-digit RČ carry a check
    // digit, and both RČ forms validate the embedded birth date (the 9-digit RČ has
    // NO check digit, only the date). corroborations() reports the per-branch subset.
    'Czech VAT — check digit + embedded date (union of IČO and RČ branches)' => [
        CzechVat::class,
        [Corroboration::Checksum, Corroboration::EmbeddedDate],
    ],
    'Hungarian VAT — weighted mod-10 checksum only' => [
        HungarianVat::class,
        [Corroboration::Checksum],
    ],
    // Slovak VAT syntax and control scope: the IČ DPH has no check digit — its authority publishes
    // `SK[0-9]{8,10}` and no check rule — so the surface is EMPTY and a match is
    // structural only. Declaring Checksum here would advertise evidence the type
    // does not have.
    'Slovak VAT — no check rule published, so nothing to corroborate' => [
        SlovakVat::class,
        [],
    ],
    'Slovenian VAT — weighted mod-11 check digit only' => [
        SlovenianVat::class,
        [Corroboration::Checksum],
    ],
    'Croatian VAT — ISO 7064 Mod 11,10 only' => [
        CroatianVat::class,
        [Corroboration::Checksum],
    ],
    // MAXIMAL surface = union across branches: every branch carries a check digit and
    // the 10-digit EGN branch also validates the embedded birth date. The per-value
    // corroborations() credits EmbeddedDate only to a value accepted as an EGN.
    'Bulgarian VAT — check digit + embedded date (EGN branch validates the date)' => [
        BulgarianVat::class,
        [Corroboration::Checksum, Corroboration::EmbeddedDate],
    ],
    'Estonian VAT — weighted mod-10 check digit only' => [
        EstonianVat::class,
        [Corroboration::Checksum],
    ],
    'Maltese VAT — weighted mod-37 check digits only' => [
        MalteseVat::class,
        [Corroboration::Checksum],
    ],
    'Cypriot VAT — mod-26 check letter only' => [
        CypriotVat::class,
        [Corroboration::Checksum],
    ],
    // MAXIMAL surface = union across branches: the legal and old-personal forms carry
    // a check digit, and the old dated personal form also validates the embedded
    // birth date (it rejects on both date violations). The new 3[2-9] form has
    // neither, so its per-value corroborations() is empty.
    'Latvian VAT — check digit + embedded date (old dated personal form)' => [
        LatvianVat::class,
        [Corroboration::Checksum, Corroboration::EmbeddedDate],
    ],
    'Lithuanian VAT — two-stage mod-11 check digit only' => [
        LithuanianVat::class,
        [Corroboration::Checksum],
    ],
    'Luxembourg VAT — mod-89 check digits only' => [
        LuxembourgVat::class,
        [Corroboration::Checksum],
    ],
]);

it('orders corroboration depth CNP >= CF > PESEL > Partita IVA', function (): void {
    $depth = fn (string $class): int => count($class::corroboration());

    expect($depth(Cnp::class))->toBe(3)
        ->and($depth(CodiceFiscale::class))->toBe(3)
        ->and($depth(Pesel::class))->toBe(2)
        ->and($depth(PartitaIva::class))->toBe(1)
        // Most VAT numbers sit at the shallowest depth — checksum only — but the
        // four whose personal-code branches also validate an embedded birth date
        // (CZ/BG/LV, and the EU facade that routes to them) have a depth-2 MAXIMAL
        // surface. The per-value corroborations() still narrows each branch.
        ->and($depth(GermanVat::class))->toBe(1)
        ->and($depth(EuVat::class))->toBe(2)
        ->and($depth(PolishVat::class))->toBe(1)
        ->and($depth(DutchVat::class))->toBe(1)
        ->and($depth(FrenchVat::class))->toBe(1)
        ->and($depth(SpanishVat::class))->toBe(1)
        ->and($depth(RomanianVat::class))->toBe(1)
        ->and($depth(BelgianVat::class))->toBe(1)
        ->and($depth(SwedishVat::class))->toBe(1)
        ->and($depth(AustrianVat::class))->toBe(1)
        ->and($depth(PortugueseVat::class))->toBe(1)
        ->and($depth(FinnishVat::class))->toBe(1)
        ->and($depth(DanishVat::class))->toBe(1)
        ->and($depth(GreekVat::class))->toBe(1)
        ->and($depth(IrishVat::class))->toBe(1)
        ->and($depth(CzechVat::class))->toBe(2)
        ->and($depth(HungarianVat::class))->toBe(1)
        ->and($depth(SlovakVat::class))->toBe(0)   // Slovak VAT syntax and control scope: structural match only
        ->and($depth(SlovenianVat::class))->toBe(1)
        ->and($depth(CroatianVat::class))->toBe(1)
        ->and($depth(BulgarianVat::class))->toBe(2)
        ->and($depth(EstonianVat::class))->toBe(1)
        ->and($depth(MalteseVat::class))->toBe(1)
        ->and($depth(CypriotVat::class))->toBe(1)
        ->and($depth(LatvianVat::class))->toBe(2)
        ->and($depth(LithuanianVat::class))->toBe(1)
        ->and($depth(LuxembourgVat::class))->toBe(1)
        // The one invariant the collision test rests on:
        ->and($depth(Pesel::class))->toBeGreaterThan($depth(PartitaIva::class));
});

it('declares, for each branch, exactly the corroboration that branch executes', function (string $class, string $value, array $expected): void {
    // A branch is credited only the evidence it actually checked: the nine-digit
    // rodné číslo has a date and no check digit, the CZ leading-6 form neither.
    $now = new DateTimeImmutable('2026-07-23', new DateTimeZone('UTC'));
    $wantsNow = false;
    foreach ((new ReflectionMethod($class, 'tryParse'))->getParameters() as $parameter) {
        if ($parameter->getName() === 'now') {
            $wantsNow = true;
        }
    }
    $parsed = $wantsNow ? $class::tryParse($value, now: $now) : $class::tryParse($value);
    expect($parsed)->not->toBeNull("{$value} no longer validates as {$class}");

    $declared = $parsed instanceof BranchCorroborated ? $parsed->corroborations() : $parsed::corroboration();
    $declared = array_map(static fn (Corroboration $c): string => $c->value, $declared);
    sort($declared);
    sort($expected);

    expect($declared)->toBe($expected);
})->with([
    'CZ\\Vat nine-digit rodné číslo: date, no check digit' => [CzechVat::class, '991231581', ['embedded_date']],
    'CZ\\Vat ten-digit rodné číslo: both' => [CzechVat::class, '7103194175', ['checksum', 'embedded_date']],
    'CZ\\Vat IČO: checksum only' => [CzechVat::class, '81716753', ['checksum']],
    'CZ\\Vat leading-6 form: structure only' => [CzechVat::class, '612402963', []],
    'BG\\Vat EGN form: date validated' => [BulgarianVat::class, '0203150001', ['checksum', 'embedded_date']],
    'BG\\Vat nine-digit legal entity' => [BulgarianVat::class, '700000007', ['checksum']],
    'BG\\Vat ten-digit foreigner form (date not enforced)' => [BulgarianVat::class, '5000000005', ['checksum']],
    'BG\\Vat ten-digit other form' => [BulgarianVat::class, '5001000006', ['checksum']],
    'LV\\Vat personal code with a date' => [LatvianVat::class, '16117512867', ['checksum', 'embedded_date']],
    'LV\\Vat legal entity' => [LatvianVat::class, '52000000000', ['checksum']],
    'LV\\Vat dateless personal code' => [LatvianVat::class, '32729407152', []],
    'RO\\Cnp ordinary county' => [Cnp::class, '2251101269813', ['checksum', 'embedded_date', 'region_table']],
    'RO\\Cnp Bucharest sector' => [Cnp::class, '1850327414665', ['checksum', 'embedded_date', 'region_table']],
    'RO\\Cnp defunct sector 47' => [Cnp::class, '1750615476690', ['checksum', 'embedded_date', 'region_table']],
    'RO\\Cnp listed county 47 after 1979' => [Cnp::class, '1900515471235', ['checksum', 'embedded_date', 'region_table']],
    'RO\\Cnp legacy county 48' => [Cnp::class, '1610910480118', ['checksum', 'embedded_date']],
]);

it('shares the highest confidence between the four personal identifiers matching a legacy county 48 control', function (): void {
    $value = '1610910480118';
    $list = Stdnum::detect($value, Scope::kind(Kind::Person), now: new DateTimeImmutable('2026-12-04 UTC'));
    $evidence = [];
    foreach ($list->top() as $candidate) {
        expect($candidate->parsed?->compact())->toBe($value);
        $evidence[$candidate->id] = $candidate->corroborations;
    }

    $checksumAndDate = [Corroboration::Checksum, Corroboration::EmbeddedDate];
    expect($evidence)->toBe([
        MontenegrinJmbg::class => $checksumAndDate,
        MacedonianJmbg::class => [Corroboration::EmbeddedDate, Corroboration::RegionTable],
        Cnp::class => $checksumAndDate,
        Emso::class => $checksumAndDate,
    ])->and($list->isAmbiguous())->toBeTrue()
        ->and($list->best())->toBeNull();
});

it('never lets the EU facade report a corroboration outside its own static surface', function (): void {
    // corroborations() is a subset of corroboration(): the facade's static surface
    // must cover every branch any delegate can report.
    $static = array_map(static fn (Corroboration $c): string => $c->value, EuVat::corroboration());

    foreach (['DE135792460', 'CZ991231581', 'CZ7103194175', 'LV16117512867', 'BG0203150001', 'CZ612402963'] as $value) {
        $eu = EuVat::tryParse($value);
        expect($eu)->not->toBeNull("{$value} no longer validates as EU\\Vat");
        foreach ($eu->corroborations() as $dimension) {
            expect($static)->toContain($dimension->value);
        }
    }
});
