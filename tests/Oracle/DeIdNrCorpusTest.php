<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\DE\IdNr;
use Stdnum\DE\InvalidIdNrException;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed DE IdNr oracle corpus
 * (tests/Oracle/fixtures/de-idnr.json). The IdNr embeds no date, so there is no
 * future-birth-date rule and no divergence: our verdict and reason match python-stdnum
 * `de/idnr` on every row.
 */

$corpusFile = __DIR__.'/fixtures/de-idnr.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed DE IdNr oracle corpus', function (array $case): void {
    expect(IdNr::isValid($case['input']))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            IdNr::parse($case['input']);
        } catch (InvalidIdNrException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);
