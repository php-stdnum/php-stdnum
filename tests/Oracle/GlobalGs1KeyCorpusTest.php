<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Gln;
use Stdnum\Global\Sscc;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays complete source-adjudicated GLN and SSCC fixtures without a registry claim', function (string $class, string $id, int $expected): void {
    expect(class_exists($class))->toBeTrue();
    $cases = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/global-'.$id.'.json');
    expect($cases)->toHaveCount($expected);
    foreach ($cases as $case) {
        expect($class::isValid($case['input']))->toBe($case['valid'])
            ->and($class::check($case['input'])?->value)->toBe($case['reason']);
    }
})->with([[Gln::class, 'gln', 145], [Sscc::class, 'sscc', 197]]);
