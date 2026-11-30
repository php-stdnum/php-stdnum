<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CZ\InvalidVatException;
use Stdnum\CZ\Vat;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed CZ VAT (DIČ) oracle corpus
 * (tests/Oracle/fixtures/cz-vat.json). The corpus encodes OUR verdict. We agree
 * with python-stdnum `cz/dic` on every time-stable case except five documented
 * divergences (CZ VAT), each flagged in the corpus notes:
 *   - reason only (both reject): a bad embedded RČ date is invalid_date here,
 *     invalid_component in python-stdnum (1103494097, 211238867);
 *   - we accept, python rejects: an 8-digit legal number beginning with 9
 *     (dropped unsourced rule, 90000005), a leading-6 form failing python's
 *     unsourced special check digit (612402960), and a 9-digit RČ that decodes
 *     the official 18YY branch python mislabels InvalidLength (590312038);
 *   - we reject, python accepts: the RČ mod-10 checksum exception, now required
 *     to be whole-divisible by 11 (8501010090).
 * The sixth divergence — future-birth-date rule — is time-dependent (it needs an injected
 * reference `now`), so it lives in tests/CZ/Vat/VatTest.php, not this corpus.
 */

$corpusFile = __DIR__.'/fixtures/cz-vat.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed CZ VAT oracle corpus', function (array $case): void {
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
