<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Iso6346;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays the complete independent container formation corpus without an assignment claim', function (): void {
    $file = __DIR__.'/fixtures/global-iso6346.json';
    expect(is_file($file))->toBeTrue();
    $cases = (new FixtureCorpusRunner())->load($file);
    expect($cases)->toHaveCount(207);
    foreach ($cases as $case) {
        expect(Iso6346::isValid($case['input']))->toBe($case['valid'])
            ->and(Iso6346::check($case['input'])?->value)->toBe($case['reason']);
    }
});
