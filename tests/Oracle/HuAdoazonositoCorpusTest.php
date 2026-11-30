<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\HU\Adoazonosito;
use Stdnum\HU\InvalidAdoazonositoException;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Regression corpus for the HU adóazonosító jel
 * (tests/Oracle/fixtures/hu-adoazonosito.json). python-stdnum has NO module for
 * this number, so there is no differential oracle: the algorithm (statute
 * 1996. évi XX. törvény + the verified state-exam examples) is ground truth, the
 * RO-CNP approach. Every row is evaluated at the fixed reference
 * now = 2026-06-15 (UTC). See docs/reference/hu.md#hu-adoazonosito-provenance.
 */

$corpusFile = __DIR__.'/fixtures/hu-adoazonosito.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed HU adóazonosító jel corpus', function (array $case): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

    expect(Adoazonosito::isValid($case['input'], $now))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            Adoazonosito::parse($case['input'], $now);
        } catch (InvalidAdoazonositoException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);
