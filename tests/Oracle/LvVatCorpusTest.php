<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\LV\InvalidVatException;
use Stdnum\LV\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed LV VAT (PVN) oracle corpus
 * (tests/Oracle/fixtures/lv-vat.json). The corpus encodes OUR verdict, and on
 * every time-stable case we agree with python-stdnum `lv/pvn` on validity and
 * reason. The sole divergence — future-birth-date rule on the old personal form (LV VAT) — is
 * time-dependent, so it is pinned in tests/LV/Vat/VatTest.php with an injected
 * `now` rather than committed here.
 */

$corpusFile = __DIR__.'/fixtures/lv-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed LV VAT oracle corpus', function (array $case): void {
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
