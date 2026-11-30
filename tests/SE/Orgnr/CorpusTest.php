<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\SE\Orgnr;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays the independently sourced Orgnr comparison corpus', function (): void {
    expect(class_exists(Orgnr::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/../../Oracle/fixtures/se-orgnr.json');
    expect($rows)->toHaveCount(18);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect(Orgnr::isValid($row['input']))->toBe($row['valid'])->and(Orgnr::check($row['input']))->toBe($reason);
    }
});
