<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Isni;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays independently source adjudicated ISNI structure without registry assignment claims', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/global-isni.json');
    expect($rows)->toHaveCount(360);
    foreach ($rows as $row) {
        expect(Isni::isValid($row['input']))->toBe($row['valid'])
            ->and(Isni::check($row['input'])?->value)->toBe($row['reason']);
    }
});
