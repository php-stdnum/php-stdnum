<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\SK\InvalidRcException;
use Stdnum\SK\Rc;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

/*
 * Differential regression against the committed SK rodné číslo oracle corpus
 * (tests/Oracle/fixtures/sk-rc.json). python-stdnum's sk/rc merely re-exports
 * cz/rc, so the oracle CANNOT tell the two schemes apart — but Act 301/1995 §2
 * and the Czech ČSSZ rules genuinely differ: Slovakia has no Czech
 * `+20` month band and no `000`-serial prohibition. Those Slovak-specific
 * verdicts therefore DIVERGE from the oracle and are pinned per row (docs/reference/sk.md#sk-rc-provenance).
 * Every row is evaluated at the fixed reference now = 2026-06-15 (UTC); dates in
 * the future are rejected by future-birth-date rule where python-stdnum accepts them.
 */

$corpusFile = __DIR__.'/fixtures/sk-rc.json';
$cases = (new FixtureCorpusRunner())->load($corpusFile);

$dataset = [];
foreach ($cases as $case) {
    $dataset[$case['input']] = [$case];
}

it('agrees with the committed SK rodné číslo oracle corpus', function (array $case): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

    expect(Rc::isValid($case['input'], $now))->toBe($case['valid']);

    if (! $case['valid'] && $case['reason'] !== null) {
        $reason = null;
        try {
            Rc::parse($case['input'], $now);
        } catch (InvalidRcException $e) {
            $reason = $e->reason instanceof BackedEnum ? $e->reason->value : null;
        }

        expect($reason)->toBe($case['reason']);
    }
})->with($dataset);
