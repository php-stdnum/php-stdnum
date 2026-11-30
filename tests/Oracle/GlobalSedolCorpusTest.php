<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Sedol;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays source first SEDOL arithmetic and independent lexical and legacy expectations', function (): void {
    expect(class_exists(Sedol::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/global-sedol.json');
    expect($rows)->toHaveCount(17);
    foreach ($rows as $row) {
        expect(Sedol::isValid($row['input']))->toBe($row['valid'])
            ->and(Sedol::check($row['input'])?->value)->toBe($row['reason']);
    }
});
