<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Orcid;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays source adjudicated ORCID syntax without any assigned or authenticated holder assertion', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/global-orcid.json');
    expect($rows)->toHaveCount(376);
    foreach ($rows as $row) {
        expect(Orcid::isValid($row['input']))->toBe($row['valid'])
            ->and(Orcid::check($row['input'])?->value)->toBe($row['reason']);
    }
});
