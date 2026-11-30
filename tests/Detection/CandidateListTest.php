<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Detection\Candidate;
use Stdnum\Detection\CandidateList;
use Stdnum\Iso;
use Stdnum\IT\PartitaIva\PartitaIva;
use Stdnum\Kind;
use Stdnum\PL\Pesel\Pesel;
use Stdnum\RO\Cnp\Cnp;

/**
 * @param  list<Corroboration>  $corroborations
 */
function candidate(string $id, string $name, Iso $iso, Kind $kind, array $corroborations): Candidate
{
    /** @var class-string<\Stdnum\Contract\Detectable> $id */
    return new Candidate($id, $name, $iso, $kind, [$kind], null, $corroborations, null, false);
}

it('exposes confidence as corroboration depth', function (): void {
    $c = candidate(Cnp::class, 'CNP', Iso::RO, Kind::Person, [
        Corroboration::Checksum, Corroboration::EmbeddedDate, Corroboration::RegionTable, Corroboration::CrossField,
    ]);

    expect($c->confidence())->toBe(4);
});

it('ranks highest-confidence-first regardless of input order', function (): void {
    $low = candidate(PartitaIva::class, 'Partita IVA', Iso::IT, Kind::Vat, [Corroboration::Checksum]);
    $high = candidate(Cnp::class, 'CNP', Iso::RO, Kind::Person, [
        Corroboration::Checksum, Corroboration::EmbeddedDate, Corroboration::RegionTable, Corroboration::CrossField,
    ]);
    $mid = candidate(Pesel::class, 'PESEL', Iso::PL, Kind::Person, [Corroboration::Checksum, Corroboration::EmbeddedDate]);

    $list = new CandidateList([$low, $high, $mid]); // deliberately unsorted

    expect($list->best()?->id)->toBe(Cnp::class)
        ->and(array_map(static fn (Candidate $c): string => $c->id, $list->all()))
        ->toBe([Cnp::class, Pesel::class, PartitaIva::class])
        ->and($list->count())->toBe(3)
        ->and(iterator_to_array($list))->toHaveCount(3);

    // A strict winner is unambiguous: best() returns it, top() is the singleton.
    expect($list->isAmbiguous())->toBeFalse()
        ->and(array_map(static fn (Candidate $c): string => $c->id, $list->top()))->toBe([Cnp::class]);
});

it('is empty and best-less when nothing matched', function (): void {
    $empty = new CandidateList([]);

    expect($empty->isEmpty())->toBeTrue()
        ->and($empty->best())->toBeNull()
        ->and($empty->count())->toBe(0)
        ->and($empty->all())->toBe([]);
});

it('breaks confidence ties deterministically by number-type id (display order only)', function (): void {
    // Two equal-depth candidates: order must be stable by class id (ascending).
    $a = candidate(Pesel::class, 'PESEL', Iso::PL, Kind::Person, [Corroboration::Checksum]);
    $b = candidate(PartitaIva::class, 'Partita IVA', Iso::IT, Kind::Vat, [Corroboration::Checksum]);

    $ids = static fn (CandidateList $l): array => array_map(static fn (Candidate $c): string => $c->id, $l->all());

    // 'Stdnum\IT\...' sorts before 'Stdnum\PL\...', so IVA precedes PESEL either way.
    expect($ids(new CandidateList([$a, $b])))->toBe([PartitaIva::class, Pesel::class])
        ->and($ids(new CandidateList([$b, $a])))->toBe([PartitaIva::class, Pesel::class]);
});

it('refuses to invent a winner when the top confidence is tied', function (): void {
    // Two equal-depth candidates (both checksum-only). The lexical id order that
    // makes the display stable is NOT evidence, so best() must return null rather
    // than hand back the alphabetically-first class as an inferred country.
    $a = candidate(Pesel::class, 'PESEL', Iso::PL, Kind::Person, [Corroboration::Checksum]);
    $b = candidate(PartitaIva::class, 'Partita IVA', Iso::IT, Kind::Vat, [Corroboration::Checksum]);

    $list = new CandidateList([$a, $b]);

    expect($list->isAmbiguous())->toBeTrue()
        ->and($list->best())->toBeNull()
        // top() still exposes the tied equivalence class (in stable display order)
        // for a caller-supplied jurisdictional prior.
        ->and(array_map(static fn (Candidate $c): string => $c->id, $list->top()))
        ->toBe([PartitaIva::class, Pesel::class])
        ->and($list->all())->toHaveCount(2);
});

it('top() and isAmbiguous() are empty/false for no matches', function (): void {
    $empty = new CandidateList([]);

    expect($empty->top())->toBe([])
        ->and($empty->isAmbiguous())->toBeFalse()
        ->and($empty->best())->toBeNull();
});

/**
 * @param  list<Corroboration>  $corroborations
 */
function broadCandidate(string $id, Iso $iso, Kind $kind, array $corroborations): Candidate
{
    /** @var class-string<\Stdnum\Contract\Detectable> $id */
    return new Candidate($id, $id, $iso, $kind, [$kind], null, $corroborations, null, true);
}

it('suppresses best() for a broad scan spanning two jurisdictions, even without a depth tie', function (): void {
    // The false-confidence shape: a deeper foreign reading (depth 2) outranks the
    // origin (depth 0) under everything(). There is NO tie, so depth-tie honesty
    // cannot catch it — a broad scan across jurisdictions is ambiguous by
    // construction, because depth ranks structure within a type, not the issuer.
    $foreign = broadCandidate(PartitaIva::class, Iso::IT, Kind::Vat, [Corroboration::Checksum, Corroboration::EmbeddedDate]);
    $origin = broadCandidate(Pesel::class, Iso::PL, Kind::Person, []);

    $list = new CandidateList([$foreign, $origin]);

    expect($list->isAmbiguous())->toBeTrue()
        ->and($list->best())->toBeNull()
        // The strongest reading is still visible via top()/all() for a caller prior,
        // it is simply not returned as an inferred winner.
        ->and($list->top())->toBe([$foreign])
        ->and($list->count())->toBe(2);
});

it('keeps best() for a broad scan that stays within one jurisdiction', function (): void {
    // Same broadScan flag, one country: depth ranking is meaningful (no cross-border
    // coincidence), so the deeper reading wins and a single-candidate scan resolves.
    $deep = broadCandidate(Cnp::class, Iso::RO, Kind::Person, [Corroboration::Checksum, Corroboration::EmbeddedDate]);
    $shallow = broadCandidate('Stdnum\\RO\\Vat', Iso::RO, Kind::Vat, [Corroboration::Checksum]);

    $sameCountry = new CandidateList([$deep, $shallow]);
    expect($sameCountry->isAmbiguous())->toBeFalse()
        ->and($sameCountry->best()?->id)->toBe(Cnp::class);

    $solo = new CandidateList([$deep]);
    expect($solo->isAmbiguous())->toBeFalse()
        ->and($solo->best()?->id)->toBe(Cnp::class);
});
