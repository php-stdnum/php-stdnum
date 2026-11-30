<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Iswc;

it('replays three bounded first party work code observations separately from structural illustrations', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/observed-works.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['evidence_kind'])->toBe('first_party_displayed_work_codes')
        ->and($fixture['observations'])->toHaveCount(3);
    $observed = [];
    foreach ($fixture['observations'] as $row) {
        expect($row['type'])->toBe('global.iswc')->and($row['registry_confirmed'])->toBeFalse()
            ->and($row['current_rights_verified'])->toBeFalse()->and($row['source_url'])->toBe('https://davidpentecost.com/')
            ->and($row['iswc'])->toMatch('/\AT[0-9]{10}\z/D')->and($row['source_sha256'])->toMatch('/\A[a-f0-9]{64}\z/D')
            ->and(Iswc::parse($row['displayed'])->compact())->toBe($row['iswc'])->and(Iswc::check($row['iswc']))->toBeNull();
        $observed[] = [$row['iswc'], $row['title'], $row['catalogue_reference']];
    }
    expect($observed)->toBe([
        ['T3071158566', 'Lullaby-Mazurka', 'Op. 01'],
        ['T3071162460', 'Fantasia', 'Op. 04'],
        ['T3113784815', 'Waterfalls', 'Op. 63'],
    ]);
});
