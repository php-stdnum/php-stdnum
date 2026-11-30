<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Tests\Reality\RealityCorpus;

/* Independent floors protect redistributable issuer evidence against accidental loss. */

it('never loses a reality corpus, a jurisdiction, or an issued value', function (): void {
    $all = RealityCorpus::all();

    $jurisdictions = [];
    $issuedValues = 0;
    foreach ($all as $corpus) {
        if ($corpus->country !== null) {
            $jurisdictions[$corpus->country] = true;
        }
        if ($corpus->expectation === RealityCorpus::EXPECT_ISSUED) {
            $issuedValues += count($corpus->values);
        }
    }

    expect(count($all))->toBeGreaterThanOrEqual(64, 'The public issuer corpus lost a fixture.');
    expect(count($jurisdictions))->toBeGreaterThanOrEqual(44, 'A jurisdiction lost its last corpus.');
    // Count only issued observations with documented redistribution terms.
    expect($issuedValues)->toBeGreaterThanOrEqual(1940, 'Issued values fell. Every one of these is an authority-vouched number the validator must accept.');
});

it('keeps at least one issued corpus per jurisdiction that has one today', function (): void {
    // A per-jurisdiction floor, because a global count hides a swap: deleting
    // Cyprus and adding two Lithuanian values keeps the total up while removing a
    // whole member state from the evidence base.
    $withIssued = [];
    foreach (RealityCorpus::all() as $corpus) {
        if ($corpus->expectation === RealityCorpus::EXPECT_ISSUED && $corpus->country !== null) {
            $withIssued[$corpus->country] = true;
        }
    }
    $actual = array_keys($withIssued);
    sort($actual);

    $pinned = [
        'AD', 'AO', 'AT', 'AU', 'BA', 'BE', 'BG', 'BH', 'BR', 'CA', 'CY', 'CZ', 'DE', 'DK', 'EE', 'EG', 'ES', 'FI', 'FO', 'FR', 'GB', 'GR',
        'HR', 'HU', 'IE', 'IN', 'IS', 'IT', 'JP', 'LT', 'LU', 'LV', 'MT', 'NL', 'NO', 'OM', 'PL', 'PT', 'RO',
        'SE', 'SI', 'SK', 'US', 'ZA',
    ];

    $lost = array_values(array_diff($pinned, $actual));
    expect($lost)->toBe([], 'Jurisdiction(s) with no issued-number corpus any more: '.implode(', ', $lost));
});

it('accounts for public and privately held national VAT evidence', function (): void {
    $withIssued = [];
    foreach (RealityCorpus::all() as $corpus) {
        if ($corpus->expectation === RealityCorpus::EXPECT_ISSUED) {
            $withIssued[$corpus->identifier] = true;
        }
    }

    $uncovered = [];
    foreach (Registry::byKind(Kind::Vat) as $entry) {
        // This floor covers national registrations. EU-wide schemes have distinct issuing fields.
        if ($entry['iso'] === 'EU') {
            continue;
        }
        if (! isset($withIssued[$entry['class']])) {
            $uncovered[] = $entry['class'];
        }
    }
    sort($uncovered);

    // These issued-number observations are held privately under their source terms.
    expect($uncovered)->toBe([Stdnum\CA\GstHst::class, Stdnum\CH\Vat::class]);
});
