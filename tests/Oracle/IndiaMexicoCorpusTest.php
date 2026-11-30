<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\IN\Gstin;
use Stdnum\IN\Pan;
use Stdnum\MX\Rfc;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays the independent Indian and Mexican structural corpus', function (string $class, string $file, int $population): void {
    $path = __DIR__.'/fixtures/'.$file;
    expect(is_file($path))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load($path);
    expect($rows)->toHaveCount($population);
    foreach ($rows as $row) {
        expect($class::isValid($row['input']))->toBe($row['valid'])
            ->and($class::check($row['input']) === null)->toBe($row['valid']);
    }
})->with([
    'Indian Permanent Account Number' => [Pan::class, 'in-pan.json', 7],
    'Indian GST identification' => [Gstin::class, 'in-gstin.json', 31],
    'Mexican taxpayer identifier' => [Rfc::class, 'mx-rfc.json', 33],
]);
