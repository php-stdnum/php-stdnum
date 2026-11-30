<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Registry\FakerQualityGenerator;

it('retains the exact source scope and ignored-clock construction metadata for ISIN', function (): void {
    $rows = array_column((new FakerQualityGenerator())->build()['rows'], null, 'id');
    expect($rows)->toHaveKey('global.isin');
    $row = $rows['global.isin'];
    expect(array_column($row['formation_rules'], 'evidence_grade'))->toBe(['SOURCED'])
        ->and(array_column($row['control_rules'], 'evidence_grade'))->toBe(['SOURCED'])
        ->and($row['control_applicability'])->toBe('ALL')
        ->and($row['clock']['policy'])->toBe('IGNORED');
});
