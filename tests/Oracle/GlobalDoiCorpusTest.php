<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Doi;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays source adjudicated DOI syntax without resolution registration or existence claims', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/global-doi.json');
    expect($rows)->toHaveCount(347);
    foreach ($rows as $row) {
        expect(Doi::isValid($row['input']))->toBe($row['valid'])
            ->and(Doi::check($row['input'])?->value)->toBe($row['reason']);
    }
});
