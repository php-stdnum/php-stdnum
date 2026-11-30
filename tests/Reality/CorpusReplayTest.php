<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Tests\Reality\RealityCorpus;
use Stdnum\Tests\Reality\RealityGate;

/*
 * The offline half of the reality gate: replay every committed authority corpus
 * against the validator it names.
 *
 * This runs in the ordinary suite, on every build, with no network. That is the
 * point. The live probes (ViesConformanceTest, StructuralProbeTest) can only run
 * when the Commission and the national registers are reachable — and VMI's
 * open-data endpoint was intermittently returning 502/500 while this harness was
 * being written. A gate that only works when six foreign web services are up is
 * not a gate. Fetching is therefore separated from asserting: `bin/reality-check
 * --refresh` talks to the authorities and rewrites the corpora, and this test
 * holds the line offline forever after.
 *
 * A failure here is not a flaky test. It means the library and an issuing
 * authority disagree about a real identifier.
 */

// Discovery needs filenames only. Schema and authority checks run inside the test for that file.
$dataset = [];
foreach (glob(__DIR__.'/corpora/*.json') ?: [] as $file) {
    $dataset[basename($file)] = [$file];
}

it('replays every corpus file once with its original identity and values', function () use ($dataset): void {
    $files = glob(__DIR__.'/corpora/*.json') ?: [];
    expect($dataset)->toHaveCount(count($files));

    $expected = [];
    foreach ($files as $file) {
        $raw = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $expected[basename($file)] = [
            'file' => $file,
            'identifier' => $raw['identifier'],
            'country' => $raw['country'],
            'expectation' => $raw['expectation'],
            'values' => $raw['values'],
        ];
    }

    $actual = [];
    foreach ($dataset as $name => [$file]) {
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
    ksort($expected);
    expect($actual)->toBe($expected);
});

it('never contradicts an issuing authority', function (string $file): void {
    $corpus = RealityCorpus::load($file);
    $result = RealityGate::run($corpus);

    expect($result['checked'])->toBeGreaterThan(0);

    $direction = match ($corpus->expectation) {
        RealityCorpus::EXPECT_ISSUED => 'rejects identifiers the authority published as issued (FALSE NEGATIVE)',
        RealityCorpus::EXPECT_WELL_FORMED => 'rejects identifiers the authority published as correctly formed (FALSE NEGATIVE against the issuer\'s own generator)',
        default => 'accepts identifiers the authority published as malformed (FALSE POSITIVE)',
    };

    expect($result['violations'])->toBe([], sprintf(
        "%s %s\nSource: %s (%s, fetched %s)\nThe library %s.\nOffending values: %s",
        $corpus->country,
        $corpus->identifier,
        $corpus->source['authority'] ?? '?',
        $corpus->source['endpoint'] ?? '?',
        $corpus->source['fetched'] ?? '?',
        $direction,
        implode(', ', array_slice($result['violations'], 0, 20)),
    ));
})->with($dataset);
