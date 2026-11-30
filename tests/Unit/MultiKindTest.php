<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\NumberType;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Registry\ManifestGenerator;
use Stdnum\Registry\Registry;

/*
 * Multi-kind support (Privacy and disclosure): a number type may declare several Kind facets —
 * a personal ID that is also the individual tax number is Person AND Tax. The
 * mechanism must be behaviour-preserving for every existing single-kind number:
 * their manifest entries stay byte-for-byte (no `kinds` key), and the registry
 * indexes them exactly as before. The first real dual-facet number (ES) proves
 * the byKind end-to-end; here the pure units are RED-first.
 */

// --- the attribute carries one or more kinds -------------------------------

it('exposes a single declared kind as both the primary and the one-element kinds list', function (): void {
    $meta = new NumberType(Iso::DE, Kind::Vat, 'German VAT');

    expect($meta->kind)->toBe(Kind::Vat)
        ->and($meta->kinds())->toBe([Kind::Vat]);
});

it('carries additional kinds while keeping the first as the primary kind', function (): void {
    $meta = new NumberType(Iso::NL, Kind::Person, 'BSN', additionalKinds: [Kind::Tax]);

    expect($meta->kind)->toBe(Kind::Person)
        ->and($meta->kinds())->toBe([Kind::Person, Kind::Tax]);
});

it('de-duplicates a repeated kind while preserving declaration order', function (): void {
    $meta = new NumberType(Iso::NL, Kind::Person, 'BSN', additionalKinds: [Kind::Person, Kind::Tax]);

    expect($meta->kinds())->toBe([Kind::Person, Kind::Tax]);
});

// --- the manifest entry carries `kinds` only for multi-kind types ----------

it('omits the kinds key for a single-kind type so existing entries stay byte-for-byte', function (): void {
    $entry = (new ManifestGenerator())->entryFor(
        'Stdnum\DE\Vat',
        new NumberType(Iso::DE, Kind::Vat, 'German VAT', 'Umsatzsteuer-Identifikationsnummer', 'USt-IdNr.'),
    );

    expect($entry)->toBe([
        'class' => 'Stdnum\DE\Vat',
        'iso' => 'DE',
        'kind' => 'vat',
        'name' => 'German VAT',
        'localName' => 'Umsatzsteuer-Identifikationsnummer',
        'abbreviation' => 'USt-IdNr.',
        'id' => 'de.vat',
    ])
        ->and($entry)->not->toHaveKey('kinds');
});

it('emits a kinds list for a multi-kind type, placed right after the primary kind', function (): void {
    $entry = (new ManifestGenerator())->entryFor(
        'Stdnum\Fixture\Bsn',
        new NumberType(Iso::NL, Kind::Person, 'BSN', 'Burgerservicenummer', 'BSN', additionalKinds: [Kind::Tax]),
    );

    expect($entry)->toBe([
        'class' => 'Stdnum\Fixture\Bsn',
        'iso' => 'NL',
        'kind' => 'person',
        'kinds' => ['person', 'tax'],
        'name' => 'BSN',
        'localName' => 'Burgerservicenummer',
        'abbreviation' => 'BSN',
        'id' => 'nl.bsn',
    ]);
});

// --- the registry resolves an entry's kind facets --------------------------

it('resolves a single-kind entry to its lone kind', function (): void {
    $entry = ['class' => 'X', 'iso' => 'DE', 'kind' => 'vat', 'name' => 'x', 'localName' => null, 'abbreviation' => null];

    expect(Registry::kindsOf($entry))->toBe(['vat']);
});

it('resolves a multi-kind entry to its full kinds list, indexing under each facet', function (): void {
    $entry = ['class' => 'X', 'iso' => 'NL', 'kind' => 'person', 'kinds' => ['person', 'tax'], 'name' => 'x', 'localName' => null, 'abbreviation' => null];

    expect(Registry::kindsOf($entry))->toBe(['person', 'tax'])
        ->toContain('person')
        ->toContain('tax');
});

// --- behaviour-preserving: a single-kind type indexes under only its kind ---

it('indexes a single-kind type under only its kind, never an unrelated facet', function (): void {
    Registry::flush();

    // Every VAT number is single-kind: it appears under Vat and under no other
    // facet — the multi-kind change must not leak a second kind onto it.
    expect(array_column(Registry::byKind(Kind::Vat), 'class'))->toContain('Stdnum\DE\Vat')
        ->and(array_column(Registry::byKind(Kind::Person), 'class'))->not->toContain('Stdnum\DE\Vat')
        ->and(array_column(Registry::byKind(Kind::Tax), 'class'))->not->toContain('Stdnum\DE\Vat');
});
