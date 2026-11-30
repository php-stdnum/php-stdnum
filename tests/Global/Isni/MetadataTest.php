<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Detection\Scope;
use Stdnum\Doctrine\TypeGenerator;
use Stdnum\Kind;
use Stdnum\Registry\FakerQualityGenerator;
use Stdnum\Registry\Registry;
use Stdnum\Scheme;

it('adds public identity kind without imposing person company work or recording membership', function (): void {
    expect(array_column(Kind::cases(), 'value'))->toBe([
        'person', 'company', 'tax', 'vat', 'bank', 'security', 'product', 'recording', 'musical_work', 'public_identity', 'audiovisual_work', 'object', 'customs', 'document', 'postal_routing', 'economic_activity',
    ]);
    $kind = Kind::tryFrom('public_identity');
    expect($kind)->not->toBeNull();
    expect(array_column(Registry::byKind($kind), 'id'))->toBe(['global.isil', 'global.isni', 'global.orcid', 'global.ror', 'nl.brin'])
        ->and(array_column(Scope::kind($kind)->resolve(), 'id'))->toBe(['global.isil', 'global.isni', 'global.orcid', 'global.ror', 'nl.brin'])
        ->and(array_column(Registry::byKind(Kind::MusicalWork), 'id'))->toBe(['global.iswc'])
        ->and(array_column(Registry::byKind(Kind::Recording), 'id'))->toBe(['global.isrc'])
        ->and(array_column(Registry::byKind(Kind::Person), 'id'))->not->toContain('global.isni')
        ->and(array_column(Registry::byKind(Kind::Company), 'id'))->not->toContain('global.isni');
});

it('registers one ISNI global public identity and its generated Doctrine name', function (): void {
    $rows = array_column(Registry::all(), null, 'id');
    expect($rows)->toHaveKey('global.isni');
    expect($rows['global.isni'])->toBe([
        'class' => 'Stdnum\\Global\\Isni', 'iso' => null, 'scheme' => 'global',
        'kind' => 'public_identity', 'name' => 'International Standard Name Identifier',
        'localName' => null, 'abbreviation' => 'ISNI', 'id' => 'global.isni',
    ])->and(array_column(Scope::global()->resolve(), 'id'))->toContain('global.isni')
        ->and(Registry::byScheme(Scheme::Global))->toContain($rows['global.isni']);
    expect($rows['global.isni']['class'])->not->toBe($rows['global.orcid']['class'] ?? null);
    $types = (new TypeGenerator())->definitions([$rows['global.isni']]);
    expect($types)->toBe(['stdnum_global_isni' => [
        'id' => 'global.isni', 'class' => 'Stdnum\\Global\\Isni',
        'type' => 'Stdnum\\Doctrine\\Types\\Generated\\GlobalIsniType',
    ]]);
});

it('grades exact ISO control independently of official assignment and holder existence', function (): void {
    $rows = array_column((new FakerQualityGenerator())->build()['rows'], null, 'id');
    expect($rows)->toHaveKey('global.isni');
    $row = $rows['global.isni'];
    expect($row['fakeable'])->toBeTrue()->and($row['quality_levels'])->toBe(['CONTROL_CONSTRAINED'])
        ->and($row['formation_rules'])->toBe([])->and($row['control_rules'])->toHaveCount(1)
        ->and($row['control_rules'][0]['evidence_grade'])->toBe('SOURCED')
        ->and($row['control_applicability'])->toBe('ALL')->and($row['clock']['policy'])->toBe('IGNORED')
        ->and($row['rng']['local_draws'])->toBe('15')
        ->and(array_column($row['options'], 'name'))->toBe(['seed', 'now'])
        ->and($row['assignment'])->toBe(array_fill_keys([
            'issued', 'unissued', 'reserved', 'unique', 'fictional', 'holder_association', 'current_status',
        ], false));
});
