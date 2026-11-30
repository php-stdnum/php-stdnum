<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CA\BusinessNumber;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays every independently frozen BN lexical fixture without issuer claims', function (): void {
    $file = __DIR__.'/fixtures/ca-businessnumber.json';
    expect(is_file($file))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load($file);
    expect($rows)->toHaveCount(40)
        ->and(array_count_values(array_map(static fn (array $row): int => (int) $row['valid'], $rows)))->toBe([1 => 6, 0 => 34]);
    foreach ($rows as $row) {
        expect(BusinessNumber::isValid($row['input']))->toBe($row['valid'])
            ->and(BusinessNumber::check($row['input'])?->value)->toBe($row['reason']);
    }
});
