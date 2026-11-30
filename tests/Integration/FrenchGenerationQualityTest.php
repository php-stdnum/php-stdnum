<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Registry\FakerQualityGenerator;

it('describes ordinary French structural generation without claiming special allocation', function (): void {
    $rows = array_column((new FakerQualityGenerator())->build()['rows'], null, 'id');
    expect(array_keys($rows))->toContain('fr.siren', 'fr.siret');
    foreach (['fr.siren', 'fr.siret'] as $id) {
        expect($rows[$id]['quality_levels'])->toBe(['SOURCE_CONSTRAINED', 'CONTROL_CONSTRAINED'])
            ->and($rows[$id]['clock']['policy'])->toBe('IGNORED')
            ->and($rows[$id]['control_applicability'])->toBe('ALL');
        foreach (array_merge($rows[$id]['formation_rules'], $rows[$id]['control_rules']) as $rule) {
            expect($rule['evidence_grade'])->toBe('SOURCED');
        }
        foreach ($rows[$id]['assignment'] as $guarantee) {
            expect($guarantee)->toBeFalse();
        }
    }
});
