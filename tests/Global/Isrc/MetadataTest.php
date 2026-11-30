<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Kind;
use Stdnum\Registry\FakerQualityGenerator;

it('adds a recording purpose without changing the existing kind values', function (): void {
    expect(array_column(Kind::cases(), 'value'))->toBe([
        'person', 'company', 'tax', 'vat', 'bank', 'security', 'product', 'recording', 'musical_work', 'public_identity', 'audiovisual_work', 'object', 'customs', 'document', 'postal_routing', 'economic_activity',
    ]);
});

it('grades ISRC agency constrained construction without a fabricated control', function (): void {
    $rows = array_column((new FakerQualityGenerator())->build()['rows'], null, 'id');
    expect($rows)->toHaveKey('global.isrc');
    $row = $rows['global.isrc'];
    expect($row['fakeable'])->toBeTrue()
        ->and($row['quality_levels'])->toBe(['SOURCE_CONSTRAINED'])
        ->and($row['control_applicability'])->toBe('NONE')
        ->and($row['control_rules'])->toBe([])
        ->and($row['clock']['policy'])->toBe('IGNORED')
        ->and($row['assignment'])->toBe(array_fill_keys([
            'issued', 'unissued', 'reserved', 'unique', 'fictional', 'holder_association', 'current_status',
        ], false));
});
