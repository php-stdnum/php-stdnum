<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Isin;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays the complete source-adjudicated ISIN fixture without an external oracle or assignment claim', function (): void {
    $cases = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/global-isin.json');
    expect($cases)->toHaveCount(730);
    foreach ($cases as $case) {
        expect(Isin::isValid($case['input']))->toBe($case['valid'])
            ->and(Isin::check($case['input'])?->value)->toBe($case['reason']);
    }
});
