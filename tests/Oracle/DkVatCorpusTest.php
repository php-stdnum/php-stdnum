<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\DK\InvalidVatException;
use Stdnum\DK\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed DK VAT (CVR) oracle corpus
 * (tests/Oracle/fixtures/dk-vat.json). The corpus encodes OUR verdict. On the
 * sourced rules (eight digits + the weighted mod-11 check) we agree with
 * python-stdnum `dk/cvr` on validity and reason. The divergences are the
 * leading-zero posture (DK VAT (CVR)): the primary source states no non-zero-leading
 * rule, so we accept a leading-zero number that passes the check (deferred to
 * VIES) and, when it fails, report invalid_checksum rather than the oracle's
 * earlier invalid_format — python-stdnum applies an unsourced leading-zero guard.
 */

$corpusFile = __DIR__.'/fixtures/dk-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed DK VAT oracle corpus', function (array $case): void {
    expect(Vat::isValid($case['input']))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            Vat::parse($case['input']);
        } catch (InvalidVatException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);
