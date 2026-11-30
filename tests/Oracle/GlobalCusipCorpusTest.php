<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Cusip;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays source first CUSIP arithmetic and independent lexical and qualified symbol expectations', function (): void {
    expect(class_exists(Cusip::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/global-cusip.json');
    expect($rows)->toHaveCount(17);
    foreach ($rows as $row) {
        expect(Cusip::isValid($row['input']))->toBe($row['valid'])
            ->and(Cusip::check($row['input'])?->value)->toBe($row['reason']);
    }
});
