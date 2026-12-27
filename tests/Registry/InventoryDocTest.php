<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Registry\InventoryDoc;
use Stdnum\Registry\Registry;
use Stdnum\Registry\UnsupportedIdentifiers;

/*
 * Guards the published capability surface against silent drift: the
 * "Implemented numbers" block is generated from the registry + interface
 * reflection, and this test fails the moment the committed document diverges from
 * what `composer generate-inventory` would write.
 */

it('keeps the published inventory in sync with the registry (run composer generate-inventory)', function (): void {
    $document = (string) file_get_contents(__DIR__.'/../../IDENTIFIERS.md');
    $committed = (new InventoryDoc())->extractBlock($document);

    expect($committed)->not->toBeNull()
        ->and($committed)->toBe((new InventoryDoc())->render());
});

it('links to the guides by address because the package ships without them', function (): void {
    expect((new InventoryDoc())->render())->not->toMatch('~\]\((?!https://|#)~');
});

it('lists every national VAT type that offers seeded generation', function (): void {
    expect((new InventoryDoc())->render())->toContain(
        'Seeded VAT generation: AD, AT, BA, BE, BG, BH, CA, CH, CY, CZ, DE, DK, EE, EG, ES, FI, FO, FR, GB, GR, HR, HU, IE, IN, IS, IT, JP, LT, LU, LV, MT, NL, NO, OM, PL, PT, RO, SE, SI, SK, ZA.',
    );
});

it('renders the stable integration IDs from the complete registry', function (): void {
    $rendered = (new InventoryDoc())->render();
    expect($rendered)->toContain('| Stable ID | Registered class |');
    foreach (Registry::all() as $entry) {
        expect($rendered)->toContain('| `'.$entry['id'].'` | `'.$entry['class'].'` |');
    }
});

it('renders actual VAT class names and tax purposes without inferring holder form', function (): void {
    $rendered = (new InventoryDoc())->render();
    expect($rendered)->toContain('Canadian GST/HST program account (format only) (`Stdnum\CA\GstHst`)')
        ->and($rendered)->not->toContain('Canadian GST/HST program account (format only) (`Stdnum\CA\Vat`)');
});

it('declares exactly the pinned set of unsupported identifier classes, by id', function (): void {
    // UnsupportedIdentifiers is the single source of truth for the gap list, and the
    // inventory is derived from it, so a deleted row and its published line would
    // vanish together. The reference is therefore this pinned id list: adding,
    // removing or renaming a declared class is a deliberate edit here.
    $expectedIds = [
        'at-bpk',
        'at-steuernummer',
        'at-zmr-zahl',
        'au-arfn',
        'au-arsn',
        'au-director-id',
        'au-wpn',
        'be-establishment-unit',
        'be-ter-register-number',
        'bg-eik-13',
        'bg-ln',
        'bg-lnch',
        'bg-nra-official-number',
        'ca-nonresident-special-account',
        'ca-program-account',
        'ca-rc-account',
        'ch-ahv11',
        'ch-other-registers',
        'cy-identity-card-number',
        'cy-social-insurance-number',
        'cz-ecp',
        'de-steuernummer-elster',
        'de-versicherungsnummer',
        'de-widnr',
        'dk-ecpr',
        'dk-erstatningspersonnummer',
        'es-klm-nif',
        'eu-eori',
        'eu-ioss-intermediary',
        'eu-ioss-vat',
        'eu-oss-vat',
        'eu-sme-ex-number',
        'fi-kanta-temporary-identifier',
        'fi-satu',
        'fi-veronumero',
        'fr-nir-provisional',
        'fr-ntt',
        'fr-numero-fiscal',
        'gb-nino-administrative',
        'gb-tax-company-registers',
        'gb-utr-long-presentation',
        'gb-xi-vat-context',
        'global-ismn',
        'gr-personal-number',
        'hu-adoszam-full',
        'hu-szemelyi-azonosito',
        'hu-taj',
        'ie-chy-number',
        'in-gst-uin',
        'it-provisional-cf',
        'lt-iltu',
        'lt-juridinio-asmens-kodas',
        'lt-vmi-register-code',
        'lu-exceptional-matricule',
        'lu-historical-matricule',
        'lu-numero-dossier',
        'mt-social-security-number',
        'mt-tin9',
        'nl-a-nummer',
        'nl-v-nummer',
        'no-mva-eight-digit',
        'no-other-person-references',
        'pl-regon',
        'pt-cc-document-number',
        'pt-nic',
        'pt-niss',
        'pt-sns-utente',
        'se-gd-nummer',
        'se-organisationsnummer',
        'se-reservnummer',
        'us-irsn',
        'us-ptin',
        'xi-vat',
    ];

    $ids = array_column(UnsupportedIdentifiers::all(), 'id');

    expect(array_unique($ids))->toBe($ids, 'every declared class has a unique id');
    sort($ids);
    expect($ids)->toBe($expectedIds);
});

it('marks an unsupported identifier recognised exactly when its row carries a matcher', function (): void {
    // The capability column identifies gaps with an executable recognition predicate.
    $lines = explode("\n", (new InventoryDoc())->render());
    $rows = UnsupportedIdentifiers::all();
    $recognised = 0;

    foreach ($rows as $gap) {
        expect($gap)->toHaveKeys(['id', 'iso', 'name', 'localName', 'relatedType', 'reason', 'source_reference']);
        $prefix = sprintf('| %s | %s | `%s` |', $gap['localName'] !== null
            ? sprintf('%s (*%s*)', $gap['name'], $gap['localName'])
            : $gap['name'], $gap['iso'] ?? $gap['scheme'] ?? '', $gap['relatedType']);
        $line = array_values(array_filter($lines, static fn (string $l): bool => str_starts_with($l, $prefix)));

        expect($line)->toHaveCount(1, $gap['id']);
        $cell = trim(explode('|', substr($line[0], strlen($prefix)))[0]);
        expect($cell)->toBe(isset($gap['matches']) ? '**recognised**' : 'declared only', $gap['id']);
        $recognised += isset($gap['matches']) ? 1 : 0;
    }

    // Both kinds exist, so the assertion above has a case of each to bite on.
    expect($recognised)->toBeGreaterThan(0)->toBeLessThan(count($rows));
});
