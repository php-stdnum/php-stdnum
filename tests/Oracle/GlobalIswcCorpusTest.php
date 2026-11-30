<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Iswc;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays source adjudicated ISWC rules independently of an external oracle or work registration', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/global-iswc.json');
    expect($rows)->toHaveCount(246);
    foreach ($rows as $row) {
        expect(Iswc::isValid($row['input']))->toBe($row['valid'])
            ->and(Iswc::check($row['input'])?->value)->toBe($row['reason']);
    }
});
