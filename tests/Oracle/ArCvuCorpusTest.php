<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AR\Cvu;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays source first CVU examples with strict marker reserved position lexical and independent checksum reasons', function (): void {
    expect(class_exists(Cvu::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/ar-cvu.json');
    expect($rows)->toHaveCount(14);
    foreach ($rows as $row) {
        expect(Cvu::isValid($row['input']))->toBe($row['valid'])
            ->and(Cvu::check($row['input'])?->value)->toBe($row['reason']);
    }
});
