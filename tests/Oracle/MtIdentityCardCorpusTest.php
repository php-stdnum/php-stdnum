<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\MT\IdentityCard;
use Stdnum\MT\InvalidIdentityCardException;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Regression corpus for the MT identity card number
 * (tests/Oracle/fixtures/mt-identity-card.json). python-stdnum has NO module for
 * this number, so there is no differential oracle: the sourced format (EU TIN
 * portal + OECD AEOI sheet, verbatim agreement) is ground truth, the RO-CNP
 * approach. The number has no check digit and no date, so no `now` is needed.
 * See docs/reference/mt.md#mt-identity-card-provenance.
 */

$corpusFile = __DIR__.'/fixtures/mt-identity-card.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed MT identity card corpus', function (array $case): void {
    expect(IdentityCard::isValid($case['input']))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            IdentityCard::parse($case['input']);
        } catch (InvalidIdentityCardException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);
