<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BE\Vat;
use Stdnum\Tests\Reality\KboProbe;
use Stdnum\Tests\Reality\RealityCorpus;
use Stdnum\Tests\Reality\RealityHttp;
use Stdnum\Tests\Reality\RealityVerdict;

/*
 * Live false-POSITIVE probing (group `reality-live`).
 *
 * Belgium's KBO is the one authority in this harness that separates "malformed"
 * from "not allocated", so it is the only place the library can be caught
 * accepting a structurally impossible value. That distinction is what falsified
 * the `00` control digit: `0314590400` is `ONGELDIG` while its
 * same-body companion `0314590497` is merely `NIET TOEGEWEZEN`.
 *
 * Everywhere else the harness can prove only false negatives, because VIES
 * conflates the two. The gate says so rather than implying wider coverage than
 * it has.
 */

/**
 * The values this probe asks KBO about.
 *
 * Combine authority-adjudicated ONGELDIG cases with independently constructed
 * arithmetic boundary cases so both sources of coverage are exercised.
 *
 * @return list<string>
 */
function kboProbeCandidates(): array
{
    $adjudicated = [];
    foreach (RealityCorpus::forIdentifier(Vat::class) as $corpus) {
        if ($corpus->expectation === RealityCorpus::EXPECT_STRUCTURALLY_INVALID) {
            $adjudicated = array_merge($adjudicated, $corpus->values);
        }
    }

    // Bodies divisible by 97 are exactly where the `00`/`97` collapse shows up:
    // both spellings satisfy `(body + control) % 97 === 0`, but only `97` is a
    // producible control. Kept alongside the corpus because it explores the seam
    // rather than replaying it — a constructed candidate KBO calls ONGELDIG is
    // how the corpus got its rows in the first place.
    $constructed = [];
    foreach (['03145904', '00000000', '09999999'] as $body) {
        if (((int) $body) % 97 === 0) {
            $constructed[] = $body.'00';
            $constructed[] = $body.'97';
        }
    }

    return array_values(array_unique(array_merge($adjudicated, $constructed)));
}

it('asks KBO about every value KBO already called structurally invalid', function (): void {
    // Offline and unconditional: whether the live probe covers the authority's
    // own adjudicated values is a question about the candidate list, not about
    // whether Belgium's server is up today. Asked here so that it is answered on
    // every build rather than on the days the network cooperates.
    $candidates = kboProbeCandidates();
    expect($candidates)->not->toBeEmpty();

    $adjudicated = [];
    foreach (RealityCorpus::forIdentifier(Vat::class) as $corpus) {
        if ($corpus->expectation === RealityCorpus::EXPECT_STRUCTURALLY_INVALID) {
            $adjudicated = array_merge($adjudicated, $corpus->values);
        }
    }

    expect($adjudicated)->not->toBeEmpty();
    expect(array_diff($adjudicated, $candidates))->toBe([]);
});

it('never accepts an enterprise number KBO calls structurally invalid', function (): void {
    $probe = new KboProbe(new RealityHttp(RealityHttp::defaultCacheDir()), RealityHttp::LIVE_MAX_AGE_SECONDS);

    $candidates = kboProbeCandidates();
    expect($candidates)->not->toBeEmpty();

    $falsePositives = [];
    $checked = 0;

    foreach ($candidates as $candidate) {
        $verdict = $probe->check($candidate);
        if ($verdict === RealityVerdict::Indeterminate) {
            continue;
        }

        $checked++;
        if ($verdict === RealityVerdict::StructurallyInvalid && Vat::isValid($candidate)) {
            $falsePositives[] = $candidate;
        }
    }

    expect($falsePositives)->toBe([], sprintf(
        'KBO reports these enterprise numbers structurally invalid ("Foute of ontbrekende parameter"; KBO Mobile said ONGELDIG) but the library accepts them (FALSE POSITIVE): %s',
        implode(', ', $falsePositives),
    ));

    expect($checked)->toBeGreaterThan(0, 'KBO was unreachable for every candidate — this gate did not run.');
})->group('reality-live');

it('tells an allocated, an unassigned and a malformed enterprise number apart', function (): void {
    // The gate above reads only "malformed" answers, so a probe that never gave one
    // would pass it silently. Shown here to give all three answers, on numbers KBO
    // has already classified: an issued number of tests/Reality/corpora/be-vat-issued.json,
    // and the 0314590497 / 0314590400 pair of tests/BE/Vat/TestVectors.php.
    $probe = new KboProbe(new RealityHttp(RealityHttp::defaultCacheDir()), RealityHttp::LIVE_MAX_AGE_SECONDS);

    $verdicts = array_map($probe->check(...), ['0403201185', '0314590497', '0314590400']);

    expect($verdicts)->toBe(
        [RealityVerdict::Valid, RealityVerdict::Unassigned, RealityVerdict::StructurallyInvalid],
        'KBO did not give its three answers: the probe cannot tell them apart today, so the gate above proves nothing.',
    );
})->group('reality-live');
