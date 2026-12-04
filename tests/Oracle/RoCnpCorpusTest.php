<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\RO\Cnp\Cnp;
use Stdnum\RO\Cnp\Exception\InvalidCnpException;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed RO CNP oracle corpus
 * (tests/Oracle/fixtures/ro-cnp.json). Every row is evaluated at the fixed
 * reference date the corpus was authored against:
 *
 *   now       = 2026-06-15 (UTC)
 *
 * so the now-sensitive rows (future dates, the S7/8 ambiguous-century
 * descending-recency resolution) have stable verdicts regardless of when CI runs.
 * (There is no NIF option any more: an S=9 value is always invalid_gender, and
 * the NIF is Stdnum\RO\Nif — Individual tax number (NIF) and CNP districts.) The corpus
 * encodes the library’s verdict; where python-stdnum diverges the row carries
 * a "note" explaining it — see docs/reference/ro.md#ro-cnp-provenance.
 */

$corpusFile = __DIR__.'/fixtures/ro-cnp.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed RO CNP oracle corpus', function (array $case): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

    expect(Cnp::isValid($case['input'], $now))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            Cnp::parse($case['input'], $now);
        } catch (InvalidCnpException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);

it('pins the documented python-stdnum divergences (legacy county 48, future date, S=9, sequence 000)', function () use ($cases): void {
    $byInput = [];
    foreach ($cases as $case) {
        $byInput[$case['input']] = $case;
    }

    // Published field rules and the legacy county-48 policy differ from the pinned oracle.
    $divergences = [
        '5000615486691' => 'defunct_county',    // legacy JJ=48 date boundary
        '5990615416691' => 'invalid_date',      // future date
        '9700925416697' => 'invalid_gender',    // S=9 is the NIF, a different identifier
        '1900101010003' => 'invalid_sequence',  // NNN=000 is outside the sequence domain 001-999
    ];

    foreach ($divergences as $input => $reason) {
        expect($byInput)->toHaveKey($input)
            ->and($byInput[$input]['valid'])->toBeFalse()
            ->and($byInput[$input]['reason'])->toBe($reason);
    }
});
