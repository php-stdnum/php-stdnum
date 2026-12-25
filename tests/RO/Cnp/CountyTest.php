<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\RO\Cnp\Cnp;
use Stdnum\RO\Cnp\Enum\CountyKind;
use Stdnum\RO\Cnp\Enum\Gender;
use Stdnum\RO\Cnp\Internal\Counties;
use Stdnum\Support\Random;
use Stdnum\Tests\RO\Cnp\TestVectors;

it('exposes 55 district codes (39 counties + Bucharest + 6 sectors + 2 defunct + Calarasi + Giurgiu + Unified + 4 unresolved)', function (): void {
    expect(Counties::all())->toHaveCount(55);
});

it('carries 80..83 as unresolved: listed by the jurisdiction, explained by nobody', function (string $code): void {
    $county = Counties::find($code);

    expect($county)->not->toBeNull()
        ->and($county->kind)->toBe(CountyKind::Unresolved)
        ->and($county->isoCode)->toBeNull();
})->with(['80', '81', '82', '83']);

it('keeps unresolved codes available for explicit generation', function (string $code): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO.' UTC');
    expect(Cnp::fake(county: $code, seed: 7, now: $now)->getCounty()->code)->toBe($code)
        ->and(Cnp::fake(seed: 42, now: $now)->value())->toBe(TestVectors::FAKER_SEED_42_DEFAULTS);
})->with(['80', '81', '82', '83']);

it('maps key counties with Romanian diacritics and ISO 3166-2 codes', function (string $code, string $name, string $nameAscii, ?string $iso, CountyKind $kind): void {
    $county = Counties::find($code);
    expect($county)->not->toBeNull();
    expect($county->code)->toBe($code);
    expect($county->name)->toBe($name);
    expect($county->nameAscii)->toBe($nameAscii);
    expect($county->isoCode)->toBe($iso);
    expect($county->kind)->toBe($kind);
})->with([
    ['01', 'Alba',              'Alba',              'AB',  CountyKind::County],
    ['06', 'Bistrița-Năsăud',   'Bistrita-Nasaud',   'BN',  CountyKind::County],
    ['12', 'Cluj',              'Cluj',              'CJ',  CountyKind::County],
    ['22', 'Iași',              'Iasi',              'IS',  CountyKind::County],
    ['38', 'Vâlcea',            'Valcea',            'VL',  CountyKind::County],
    ['40', 'București',         'Bucuresti',         'B',   CountyKind::BucharestMunicipality],
    ['41', 'București Sector 1', 'Bucuresti Sector 1', 'B', CountyKind::BucharestSector],
    ['46', 'București Sector 6', 'Bucuresti Sector 6', 'B', CountyKind::BucharestSector],
    ['47', 'București Sector 7 (desființat)', 'Bucuresti Sector 7 (desfiintat)', 'B', CountyKind::DefunctSector],
    ['48', 'București Sector 8 (desființat)', 'Bucuresti Sector 8 (desfiintat)', 'B', CountyKind::DefunctSector],
    ['51', 'Călărași',          'Calarasi',          'CL',  CountyKind::County],
    ['52', 'Giurgiu',           'Giurgiu',           'GR',  CountyKind::County],
    ['70', 'Cod unificat',      'Cod unificat',      null,  CountyKind::Unified],
]);

it('exports the legacy geographic labels for counties 47 and 48', function (string $value, string $code, int $sector): void {
    $now = new DateTimeImmutable('2026-12-04 UTC');
    $cnp = Cnp::parse($value, $now);
    $expected = [
        'code' => $code,
        'name' => "București Sector {$sector} (desființat)",
        'nameAscii' => "Bucuresti Sector {$sector} (desfiintat)",
        'isoCode' => 'B',
        'kind' => 'defunct_sector',
    ];

    expect($cnp->getCounty()->toArray())->toBe($expected)
        ->and($cnp->toArray($now)['county'])->toBe($expected)
        ->and($cnp->toObject($now)->county)->toBe($expected);
})->with([['1900515471235', '47', 7], ['1790803481014', '48', 8]]);

it('returns null for codes outside the valid set', function (string $code): void {
    expect(Counties::find($code))->toBeNull();
})->with(['00', '49', '50', '53', '69', '71', '99']);

it('draws the counties in the order of the official list, so a seed keeps its county', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO.' UTC');
    $birthDate = new DateTimeImmutable('1990-01-01 UTC');
    $drawn = [];
    // With the sex and the birth date given, the first random number selects one of 49 counties.
    for ($seed = 0; $seed < 1000 && count($drawn) < 49; $seed++) {
        $position = (int) floor((new Random($seed))->nextFloat() * 49);
        $drawn[$position] = Cnp::fake(gender: Gender::Male, birthDate: $birthDate, seed: $seed, now: $now)->getCounty()->code;
    }
    ksort($drawn);

    expect($drawn)->toBe(array_map(static fn (int $code): string => sprintf('%02d', $code), [...range(1, 46), 51, 52, 70]));
});

it('builds the county table once, so a lookup does not rebuild it', function (): void {
    // Every CNP parsed looks its county up, and the faker reads the whole table for a
    // random county. The same County instances on a second call show it was built once.
    expect(Counties::all())->toBe(Counties::all());
});
