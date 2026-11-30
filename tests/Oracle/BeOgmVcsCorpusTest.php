<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BE\OgmVcs;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays independently source adjudicated Belgian OGM VCS specimens', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/be-ogmvcs.json');
    expect($rows)->toHaveCount(122);
    foreach ($rows as $row) {
        expect(OgmVcs::isValid($row['input']))->toBe($row['valid'])
            ->and(OgmVcs::check($row['input'])?->value)->toBe($row['reason']);
    }
});
