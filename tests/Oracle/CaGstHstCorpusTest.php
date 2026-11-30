<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CA\GstHst;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays every independently frozen complete GST HST lexical fixture without issuer claims', function (): void {
    expect(class_exists(GstHst::class))->toBeTrue();
    $file = __DIR__.'/fixtures/ca-gsthst.json';
    expect(is_file($file))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load($file);
    expect($rows)->toHaveCount(79)
        ->and(array_count_values(array_map(static fn (array $row): int => (int) $row['valid'], $rows)))->toBe([1 => 15, 0 => 64]);
    foreach ($rows as $row) {
        expect(GstHst::isValid($row['input']))->toBe($row['valid'])
            ->and(GstHst::check($row['input'])?->value)->toBe($row['reason']);
    }
});
