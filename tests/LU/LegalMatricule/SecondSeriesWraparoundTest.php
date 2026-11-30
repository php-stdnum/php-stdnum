<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\LU\LegalMatricule;
use Stdnum\LU\LegalMatriculeSeries;

/*
 * The SARL second-series check (AM 30.03.2022) maps remainder 0 -> check 1 and
 * remainder 1 -> check 0. Both shipped anchors compute remainder 3 and 6, so
 * those two wraparound arms were reachable but untested; a transposition (the
 * ordinary series maps remainder 0 -> check 0) would go undetected for real
 * registrations. The two specimens are constructed
 * from the published weighted mod-11 (weights 5 4 3 2 7 6 5 4 3 2), legal-form
 * 24 (société à responsabilité limitée), sequence 0001 — computed from the
 * regulation, never from the validator.
 */

it('classifies a SARL matricule with remainder 0 (check digit 1) as the second series', function (): void {
    // 0002240001 -> weighted sum 44, remainder 0 -> second-series check digit 1.
    $m = LegalMatricule::parse('00022400011');

    expect($m->series)->toBe(LegalMatriculeSeries::Second)
        ->and($m->corroborations())->toBe([Corroboration::Checksum]);
});

it('classifies a SARL matricule with remainder 1 (check digit 0) as the second series', function (): void {
    // 0008240001 -> weighted sum 56, remainder 1 -> second-series check digit 0.
    $m = LegalMatricule::parse('00082400010');

    expect($m->series)->toBe(LegalMatriculeSeries::Second)
        ->and($m->corroborations())->toBe([Corroboration::Checksum]);
});
