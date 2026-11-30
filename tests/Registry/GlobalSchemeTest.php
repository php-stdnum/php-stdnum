<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Attribute\GlobalNumberType;
use Stdnum\Attribute\NumberType;
use Stdnum\Detection\Scope;
use Stdnum\Doctrine\TypeGenerator;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Region;
use Stdnum\Registry\ManifestGenerator;
use Stdnum\Registry\Registry;
use Stdnum\Scheme;

it('has a separate international identity without adding a country', function (): void {
    expect(enum_exists(Scheme::class))->toBeTrue();
    expect(Scheme::Global->value)->toBe('global')
        ->and(Iso::tryFrom('GLOBAL'))->toBeNull()
        ->and(Iso::tryFrom('XZ'))->toBeNull()
        ->and((new ReflectionParameter([NumberType::class, '__construct'], 'iso'))->getType()->getName())->toBe(Iso::class);
});

it('builds global metadata without relaxing national metadata', function (): void {
    expect(class_exists(GlobalNumberType::class))->toBeTrue();
    $generator = new ManifestGenerator();
    $meta = new GlobalNumberType(Kind::Bank, 'International specimen', abbreviation: 'TEST', id: 'global.specimen');
    $entry = $generator->globalEntryFor('Stdnum\\Global\\Specimen', $meta);
    expect($entry)->toBe([
        'class' => 'Stdnum\\Global\\Specimen', 'iso' => null, 'scheme' => 'global',
        'kind' => 'bank', 'name' => 'International specimen', 'localName' => null,
        'abbreviation' => 'TEST', 'id' => 'global.specimen',
    ]);
    $derived = $generator->globalEntryFor('Stdnum\\Global\\ExampleNumber', new GlobalNumberType(Kind::Bank, 'Example'));
    expect($derived['id'])->toBe('global.example_number');
    $longest = str_pad('global.', 256, 'a');
    expect($generator->globalEntryFor('Stdnum\\Global\\Specimen', new GlobalNumberType(Kind::Bank, 'Specimen', id: $longest))['id'])->toBe($longest);
    foreach (['de.specimen', 'GLOBAL.specimen', 'global.bad__id', 'world.specimen', 'global.bad-id', $longest.'a'] as $id) {
        expect(fn () => $generator->globalEntryFor('Stdnum\\Global\\Specimen', new GlobalNumberType(Kind::Bank, 'Specimen', id: $id)))->toThrow(InvalidArgumentException::class);
    }
    expect(fn () => $generator->entryFor('Stdnum\\DE\\Specimen', new NumberType(Iso::DE, Kind::Bank, 'Specimen', id: 'global.specimen')))->toThrow(InvalidArgumentException::class);
});

it('uses the literal global namespace in deterministic Doctrine definitions', function (): void {
    $entry = ['id' => 'global.specimen', 'class' => 'Stdnum\\Global\\Specimen'];
    $definitions = [];
    try {
        $definitions = (new TypeGenerator())->definitions([$entry]);
    } catch (InvalidArgumentException) {
        // An absent global grammar must produce an assertion RED, not a bootstrap error.
    }
    expect($definitions)->toBe(['stdnum_global_specimen' => [
        'id' => 'global.specimen', 'class' => 'Stdnum\\Global\\Specimen',
        'type' => 'Stdnum\\Doctrine\\Types\\Generated\\GlobalSpecimenType',
    ]]);
});

it('registers global schemes outside all national and regional scopes', function (): void {
    $global = array_values(array_filter(Registry::all(), static fn (array $entry): bool => str_starts_with($entry['id'], 'global.')));
    expect(array_column($global, 'id'))->toBe(['global.air_waybill', 'global.bic', 'global.bitcoin', 'global.cas_rn', 'global.cfi', 'global.cusip', 'global.doi', 'global.duns', 'global.eic', 'global.eid', 'global.eui48', 'global.figi', 'global.gln', 'global.grid', 'global.gtin12', 'global.gtin13', 'global.gtin14', 'global.gtin8', 'global.iban', 'global.iccid', 'global.imei', 'global.imeisv', 'global.imo', 'global.imsi', 'global.isan', 'global.isbn10', 'global.isbn13', 'global.isil', 'global.isin', 'global.ismn', 'global.isni', 'global.iso6346', 'global.isrc', 'global.issn', 'global.iswc', 'global.lei', 'global.meid', 'global.mic', 'global.orcid', 'global.payment_card_pan', 'global.rf_creditor_reference', 'global.ror', 'global.sedol', 'global.sepa_creditor_identifier', 'global.sscc', 'global.uetr', 'global.upi', 'global.vin', 'global.visan']);
    expect(Registry::byScheme(Scheme::Global))->toBe($global)
        ->and(Scope::global()->resolve())->toBe($global)
        ->and(array_column(Scope::kind(Kind::Bank)->resolve(), 'id'))->toBe(['ar.cbu', 'ar.cvu', 'au.bsb', 'be.ogm_vcs', 'ch.qr_reference', 'cz.bank_account', 'es.ccc', 'gb.sort_code', 'global.bic', 'global.iban', 'global.payment_card_pan', 'global.rf_creditor_reference', 'global.sepa_creditor_identifier', 'global.uetr', 'in.ifsc', 'mx.clabe', 'no.kontonummer', 'nz.bank_account', 'us.rtn'])
        ->and(array_column(Scope::kind(Kind::Company)->resolve(), 'id'))->toContain('global.lei');
    foreach ($global as $entry) {
        expect($entry['iso'])->toBeNull()->and($entry['scheme'])->toBe('global')
            ->and(Registry::resolve(strtoupper($entry['id'])))->toBe($entry);
        foreach (Iso::cases() as $iso) {
            expect(array_column(Registry::byIso($iso), 'id'))->not->toContain($entry['id']);
        }
        foreach (Region::cases() as $region) {
            expect(array_column(Registry::byRegion($region), 'id'))->not->toContain($entry['id']);
        }
    }
});

it('declares the separate ISMN namespace without fabricating a country or validator', function (): void {
    $rows = array_values(array_filter(\Stdnum\Registry\UnsupportedIdentifiers::all(), static fn (array $gap): bool => $gap['id'] === 'global-ismn'));
    expect($rows)->toHaveCount(1);
    expect($rows[0])->toHaveKey('iso')
        ->and($rows[0]['iso'])->toBeNull()->and($rows[0]['scheme'])->toBe('global')
        ->and($rows[0]['relatedType'])->toBe(\Stdnum\Global\Isbn13::class)
        ->and(isset($rows[0]['matches']))->toBeFalse();
});
