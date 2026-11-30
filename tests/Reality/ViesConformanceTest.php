<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\NationalVatNumber;
use Stdnum\Iso;
use Stdnum\Region;
use Stdnum\Tests\Reality\RealityCorpus;
use Stdnum\Tests\Reality\RealityHttp;
use Stdnum\Tests\Reality\RealityVerdict;
use Stdnum\Tests\Reality\VatRealityRouting;
use Stdnum\Tests\Reality\ViesProbe;
use Stdnum\Verification\ExistenceVerifiable;

/*
 * The live half of the reality gate for VAT numbers.
 *
 * Network-dependent, so it is excluded from the default suite (group
 * `reality-live`) and run on demand or on a schedule:
 *
 *     vendor/bin/pest --group=reality-live
 *
 * It re-asks the Commission whether each committed corpus value is still a
 * registered trader, which is what keeps the offline corpus from quietly going
 * stale. A number that VIES no longer recognises is not a failure of the
 * library — registrations lapse — so that case is reported, not asserted. The
 * only assertion is the one that matters: **VIES says valid, we must not
 * reject.**
 */

// Build the dataset from issued corpus metadata and the service capabilities of its type.
$dataset = [];
$issued = [];
foreach (glob(__DIR__.'/corpora/*.json') ?: [] as $file) {
    $raw = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    if ($raw['expectation'] !== RealityCorpus::EXPECT_ISSUED || $raw['country'] === Iso::EU->value) {
        continue;
    }
    if ($raw['country'] !== null && in_array(Iso::from($raw['country']), Region::EU->members(), true)
        && is_a($raw['identifier'], NationalVatNumber::class, true)
        && is_a($raw['identifier'], ExistenceVerifiable::class, true)) {
        $dataset[basename($file)] = [$file];
    }
    $issued[basename($file)] = [
        'file' => $file,
        'identifier' => $raw['identifier'],
        'country' => $raw['country'],
        'expectation' => $raw['expectation'],
        'values' => $raw['values'],
    ];
}

// Independently route the same issued files through the registry when the test runs.
$expectedViesFiles = static function () use ($issued): array {
    $expected = array_filter($issued, static fn (array $row): bool => VatRealityRouting::viesEligible($row['identifier']));
    ksort($expected);

    return $expected;
};

$assertCompleteViesDataset = static function (array $rows) use ($expectedViesFiles): void {
    $actual = [];
    foreach ($rows as $name => [$file]) {
        $corpus = RealityCorpus::load($file);
        $actual[$name] = [
            'file' => $corpus->file,
            'identifier' => $corpus->identifier,
            'country' => $corpus->country,
            'expectation' => $corpus->expectation,
            'values' => $corpus->values,
        ];
    }
    ksort($actual);
    expect($actual)->toBe($expectedViesFiles());
};

it('retains every eligible live VIES corpus once under its unique filename without network access', function () use ($dataset, $expectedViesFiles, $assertCompleteViesDataset): void {
    $expected = $expectedViesFiles();
    expect($expected)->toHaveCount(29)
        ->and(array_sum(array_map(static fn (array $row): int => count($row['values']), $expected)))->toBe(1813);

    $assertCompleteViesDataset($dataset);

    $routed = VatRealityRouting::partition(RealityCorpus::all())['vies'];
    expect(array_keys($dataset))->toBe(array_map(static fn (RealityCorpus $corpus): string => basename((string) $corpus->file), $routed))
        ->and(array_keys($dataset))->toHaveCount(29)
        ->and(array_keys($dataset))->toContain(
            'dk-vat-issued.json',
            'dk-vat-se-numbers-issued.json',
            'lv-vat-issued.json',
            'lv-vat-register-issued.json',
        )
        ->and(array_sum(array_map(static fn (RealityCorpus $corpus): int => count($corpus->values), $routed)))->toBe(1813);
});

it('fails live VIES file completeness when an eligible sibling corpus is omitted', function () use ($dataset, $assertCompleteViesDataset): void {
    $omitted = $dataset;
    unset($omitted['dk-vat-issued.json']);

    expect(fn () => $assertCompleteViesDataset($omitted))->toThrow(\PHPUnit\Framework\AssertionFailedError::class);
});

it('is never stricter than live VIES', function (string $file): void {
    $corpus = RealityCorpus::load($file);
    expect(VatRealityRouting::viesEligible($corpus->identifier))->toBeTrue('Only a registered VAT type eligible for VIES may be sent to the live service.');

    $probe = new ViesProbe(new RealityHttp(RealityHttp::defaultCacheDir()), RealityHttp::LIVE_MAX_AGE_SECONDS);

    /** @var class-string $class */
    $class = $corpus->identifier;

    $falseNegatives = [];
    $indeterminate = 0;
    $confirmed = 0;

    foreach ($corpus->values as $value) {
        $verdict = $probe->check($corpus->country, $value);

        if ($verdict === RealityVerdict::Indeterminate) {
            $indeterminate++;

            continue;
        }

        if ($verdict !== RealityVerdict::Valid) {
            // Deregistered since the corpus was built. Not a library defect.
            continue;
        }

        $confirmed++;
        if (! $class::isValid($value)) {
            $falseNegatives[] = $value;
        }
    }

    expect($falseNegatives)->toBe([], sprintf(
        'live VIES reports these %s numbers VALID but the library rejects them (FALSE NEGATIVE against real registered traders): %s',
        $corpus->country,
        implode(', ', $falseNegatives),
    ));

    // An all-indeterminate run proves nothing. It is reported as a SKIP, not a
    // pass: a member state's register being down is not evidence that our rules
    // are right, and it is not a defect in this library either. What must never
    // happen is a green tick for a gate that did not run.
    if ($confirmed === 0) {
        test()->markTestSkipped(sprintf(
            'GATE DID NOT RUN: VIES returned no usable answer for any %s value (%d indeterminate).',
            $corpus->country,
            $indeterminate,
        ));
    }

    expect($confirmed)->toBeGreaterThan(0);
})->with($dataset)->group('reality-live');
