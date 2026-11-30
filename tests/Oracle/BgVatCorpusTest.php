<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BG\InvalidVatException;
use Stdnum\BG\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed BG VAT (ДДС номер) oracle corpus
 * (tests/Oracle/fixtures/bg-vat.json). The corpus encodes OUR verdict, and on
 * every time-stable case we agree with python-stdnum `bg/vat` on both validity
 * and reason. The sole divergence — future-birth-date rule on the EGN form (BG VAT) — is
 * time-dependent, so it is pinned in tests/BG/Vat/VatTest.php with an injected
 * `now` rather than committed here (the runner calls isValid without a clock).
 */

$corpusFile = __DIR__.'/fixtures/bg-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed BG VAT oracle corpus', function (array $case): void {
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
