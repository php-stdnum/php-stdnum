<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CA\Itn;
use Stdnum\CA\Ttn;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays the complete independently frozen Canadian personal tax format corpora', function (string $file, string $class, int $expected): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/'.$file);
    expect($rows)->toHaveCount($expected);
    foreach ($rows as $row) {
        expect($class::isValid($row['input']))->toBe($row['valid'])
            ->and($class::check($row['input'])?->value)->toBe($row['reason']);
    }
})->with([
    'ITN format corpus' => ['ca-itn.json', Itn::class, 39],
    'TTN format corpus' => ['ca-ttn.json', Ttn::class, 40],
]);
