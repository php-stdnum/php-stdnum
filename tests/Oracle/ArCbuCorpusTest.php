<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AR\Cbu;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays source first CBU examples with strict lexical virtual marker and independent checksum reasons', function (): void {
    expect(class_exists(Cbu::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/ar-cbu.json');
    expect($rows)->toHaveCount(10);
    foreach ($rows as $row) {
        expect(Cbu::isValid($row['input']))->toBe($row['valid'])
            ->and(Cbu::check($row['input'])?->value)->toBe($row['reason']);
    }
});
