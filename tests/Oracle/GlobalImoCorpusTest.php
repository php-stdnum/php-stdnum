<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Imo;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays the complete independent IMO ship arithmetic corpus without an assignment claim', function (): void {
    expect(class_exists(Imo::class))->toBeTrue();
    $cases = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/global-imo.json');
    expect($cases)->toHaveCount(108);
    foreach ($cases as $case) {
        expect(Imo::isValid($case['input']))->toBe($case['valid'])
            ->and(Imo::check($case['input'])?->value)->toBe($case['reason']);
    }
});
