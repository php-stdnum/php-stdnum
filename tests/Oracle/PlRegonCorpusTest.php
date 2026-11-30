<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\PL\Regon;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays independently constructed Polish entity and local unit REGON rules', function (): void {
    expect(class_exists(Regon::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/pl-regon.json');
    expect($rows)->toHaveCount(210);
    foreach ($rows as $row) {
        expect(Regon::isValid($row['input']))->toBe($row['valid'])
            ->and(Regon::check($row['input'])?->value)->toBe($row['reason']);
    }
});
