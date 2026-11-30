<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Isrc;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays the IFPI source adjudicated ISRC rows without recording or external oracle claims', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/global-isrc.json');
    expect($rows)->toHaveCount(65);
    foreach ($rows as $row) {
        expect(Isrc::isValid($row['input']))->toBe($row['valid'])
            ->and(Isrc::check($row['input'])?->value)->toBe($row['reason']);
    }
});
