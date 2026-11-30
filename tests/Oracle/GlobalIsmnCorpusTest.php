<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Ismn;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays every source adjudicated ISMN row without assignment or external oracle claims', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/global-ismn.json');
    expect($rows)->toHaveCount(158);
    foreach ($rows as $row) {
        expect(Ismn::isValid($row['input']))->toBe($row['valid'])
            ->and(Ismn::check($row['input'])?->value)->toBe($row['reason']);
    }
});
