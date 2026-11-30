<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Tests\Oracle\FixtureCorpusRunner;
use Stdnum\US\Rtn;

it('replays source first ABA routing fixtures with adjudicated strict input and prefix reasons', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/us-rtn.json');
    expect($rows)->toHaveCount(351);
    foreach ($rows as $row) {
        expect(Rtn::isValid($row['input']))->toBe($row['valid'])
            ->and(Rtn::check($row['input'])?->value)->toBe($row['reason']);
    }
});
