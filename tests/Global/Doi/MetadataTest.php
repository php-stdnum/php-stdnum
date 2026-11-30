<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Fakeable;
use Stdnum\Detection\Scope;
use Stdnum\Global\Doi;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Region;
use Stdnum\Registry\Registry;
use Stdnum\Stdnum as Library;
use Stdnum\Verification\ExistenceVerifiable;

it('registers DOI object syntax globally without asserting holder or existence capabilities', function (): void {
    $entry = Registry::resolve('global.doi');
    expect($entry)->toBe([
        'class' => Doi::class, 'iso' => null, 'scheme' => 'global', 'kind' => 'object',
        'name' => 'Digital Object Identifier', 'localName' => null, 'abbreviation' => 'DOI', 'id' => 'global.doi',
    ])
        ->and(Registry::resolve(Doi::class))->toBe($entry)->and(Registry::resolve('GLOBAL.DOI'))->toBe($entry)
        ->and(Registry::idFor(Doi::class))->toBe('global.doi')
        ->and(array_column(Registry::byKind(Kind::Object), 'id'))->toBe(['de.leitweg_id', 'es.cups', 'es.referencia_catastral', 'eu.banknote', 'eu.ecnumber', 'global.bitcoin', 'global.cas_rn', 'global.doi', 'global.eic', 'global.eid', 'global.eui48', 'global.gln', 'global.grid', 'global.iccid', 'global.imei', 'global.imeisv', 'global.imo', 'global.imsi', 'global.iso6346', 'global.meid', 'global.sscc', 'global.vin'])
        ->and(is_a(Doi::class, Fakeable::class, true))->toBeTrue()
        ->and(interface_exists(ExistenceVerifiable::class))->toBeTrue()
        ->and(is_a(Doi::class, ExistenceVerifiable::class, true))->toBeFalse();
    foreach (Iso::cases() as $iso) {
        expect(array_column(Scope::country($iso)->resolve(), 'id'))->not->toContain('global.doi');
    }
    foreach (Region::cases() as $region) {
        expect(array_column(Scope::region($region)->resolve(), 'id'))->not->toContain('global.doi');
    }
    foreach (Kind::cases() as $kind) {
        expect(in_array('global.doi', array_column(Scope::kind($kind)->resolve(), 'id'), true))->toBe($kind === Kind::Object);
    }
});

it('keeps zero evidence DOI aliases together and preserves higher evidence national collision ranks', function (): void {
    foreach (['10.5594/SMPTE.ST2067-21.2020', 'https://doi.org/10.5594/smpte.st2067-21.2020'] as $input) {
        foreach ([Scope::everything(), Scope::global(), Scope::kind(Kind::Object)] as $scope) {
            $candidates = Library::detect($input, $scope)->all();
            expect(array_column($candidates, 'id'))->toBe([Doi::class])
                ->and($candidates[0]->confidence())->toBe(0)->and($candidates[0]->corroborations)->toBe([])
                ->and($candidates[0]->parsed->compact())->toBe('10.5594/smpte.st2067-21.2020');
        }
    }
    // Synthetic Czech/Slovak birth-number specimen from their established tests.
    // The general future-directory DOI grammar also accepts this spelling.
    $candidates = Library::detect('710319/4175', Scope::everything())->all();
    expect(array_column($candidates, 'id'))->toBe([
        Stdnum\CZ\Rc::class, Stdnum\SK\Rc::class, Stdnum\BG\Vat::class, Doi::class, Stdnum\SK\Vat::class,
    ])->and(array_map(static fn ($candidate): int => $candidate->confidence(), $candidates))->toBe([2, 2, 1, 0, 0]);
    expect(array_column(Library::detect('710319/4175', Scope::country(Iso::CZ))->all(), 'id'))->toBe([Stdnum\CZ\Rc::class]);
});
