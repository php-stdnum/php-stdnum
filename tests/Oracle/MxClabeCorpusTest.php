<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\MX\Clabe;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays source first CLABE specimens with exact strict lexical and checksum reasons', function (): void {
    expect(class_exists(Clabe::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/mx-clabe.json');
    expect($rows)->toHaveCount(39);
    foreach ($rows as $row) {
        expect(Clabe::isValid($row['input']))->toBe($row['valid'])
            ->and(Clabe::check($row['input'])?->value)->toBe($row['reason']);
    }
});
