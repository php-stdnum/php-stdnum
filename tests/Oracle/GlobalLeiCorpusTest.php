<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Lei;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays the complete source-adjudicated LEI fixture without an external-oracle execution claim', function (): void {
    $cases = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/global-lei.json');
    expect($cases)->toHaveCount(157);
    foreach ($cases as $case) {
        expect(Lei::isValid($case['input']))->toBe($case['valid'])
            ->and(Lei::check($case['input'])?->value)->toBe($case['reason']);
    }
});
