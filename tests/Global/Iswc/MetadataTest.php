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

it('adds a musical work purpose while preserving recording and every earlier kind', function (): void {
    expect(array_column(Kind::cases(), 'value'))->toBe([
        'person', 'company', 'tax', 'vat', 'bank', 'security', 'product', 'recording', 'musical_work', 'public_identity', 'audiovisual_work', 'object', 'customs', 'document', 'postal_routing', 'economic_activity',
    ]);
    $kind = Kind::tryFrom('musical_work');
    expect($kind)->not->toBeNull();
    expect(array_column(Registry::byKind($kind), 'id'))->toBe(['global.iswc'])
        ->and(array_column(Registry::byKind(Kind::Recording), 'id'))->toBe(['global.isrc'])
        ->and(array_column(Scope::kind($kind)->resolve(), 'id'))->toBe(['global.iswc']);
});

it('registers exactly one global musical work identity and deterministic Doctrine name', function (): void {
    $rows = array_column(Registry::all(), null, 'id');
    expect($rows)->toHaveKey('global.iswc');
    expect($rows['global.iswc'])->toBe([
        'class' => 'Stdnum\\Global\\Iswc', 'iso' => null, 'scheme' => 'global',
        'kind' => 'musical_work', 'name' => 'International Standard Musical Work Code',
        'localName' => null, 'abbreviation' => 'ISWC', 'id' => 'global.iswc',
    ])->and(array_column(Scope::global()->resolve(), 'id'))->toContain('global.iswc')
        ->and(Registry::byScheme(Scheme::Global))->toContain($rows['global.iswc']);
    $types = (new TypeGenerator())->definitions([$rows['global.iswc']]);
    expect($types)->toBe(['stdnum_global_iswc' => [
        'id' => 'global.iswc', 'class' => 'Stdnum\\Global\\Iswc',
        'type' => 'Stdnum\\Doctrine\\Types\\Generated\\GlobalIswcType',
    ]]);
});

it('grades structural ISWC construction separately from assignment promises', function (): void {
    $rows = array_column((new FakerQualityGenerator())->build()['rows'], null, 'id');
    expect($rows)->toHaveKey('global.iswc');
    $row = $rows['global.iswc'];
    expect($row['fakeable'])->toBeTrue()
        ->and($row['quality_levels'])->toBe(['SOURCE_CONSTRAINED', 'CONTROL_CONSTRAINED'])
        ->and($row['formation_rules'])->toHaveCount(1)
        ->and($row['formation_rules'][0]['evidence_grade'])->toBe('SOURCED')
        ->and($row['control_rules'])->toHaveCount(1)
        ->and($row['control_rules'][0]['evidence_grade'])->toBe('CORROBORATED')
        ->and($row['control_applicability'])->toBe('ALL')
        ->and($row['clock']['policy'])->toBe('IGNORED')
        ->and($row['rng']['local_draws'])->toBe('1')
        ->and(array_column($row['options'], 'name'))->toBe(['seed', 'now'])
        ->and($row['assignment'])->toBe(array_fill_keys([
            'issued', 'unissued', 'reserved', 'unique', 'fictional', 'holder_association', 'current_status',
        ], false));
});
