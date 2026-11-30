<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Isan;
use Stdnum\Global\Visan;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays source adjudicated ISAN and V-ISAN checked text independently of registry existence', function (): void {
    foreach ([['isan', Isan::class, 1592], ['visan', Visan::class, 1718]] as [$key, $class, $count]) {
        $rows = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/global-'.$key.'.json');
        expect($rows)->toHaveCount($count);
        foreach ($rows as $row) {
            expect($class::isValid($row['input']))->toBe($row['valid'])
                ->and($class::check($row['input'])?->value)->toBe($row['reason']);
        }
    }
});
