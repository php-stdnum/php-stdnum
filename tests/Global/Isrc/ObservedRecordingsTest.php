<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Isrc;

it('retains the one exact label-printed ISRC while preserving its limited release context', function (): void {
    $fixture = json_decode(file_get_contents(__DIR__.'/observed-recordings.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['evidence_kind'])->toBe('first_party_printed_code')
        ->and($fixture['rows'])->toHaveCount(1);
    foreach ($fixture['rows'] as $row) {
        expect($row['isrc'])->toBe('NOMPP0206001')->and($row['source'])->toBe('https://www.2l.no/e-book/2L008.pdf')
            ->and($row['source_page'])->toBe(2)->and($row['individual_track'])->toBeNull()
            ->and($row['registry_confirmed'])->toBeFalse()->and($row['current_rights_verified'])->toBeFalse()
            ->and(Isrc::parse($row['isrc'])->compact())->toBe($row['isrc']);
    }
});
