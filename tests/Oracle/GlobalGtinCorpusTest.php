<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Gtin12;
use Stdnum\Global\Gtin13;
use Stdnum\Global\Gtin14;
use Stdnum\Global\Gtin8;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays each complete source-adjudicated GTIN fixture without an external oracle or assignment claim', function (string $class, int $width, int $count): void {
    $path = __DIR__.'/fixtures/global-gtin'.$width.'.json';
    expect(is_file($path))->toBeTrue();
    $cases = (new FixtureCorpusRunner())->load($path);
    expect($cases)->toHaveCount($count);
    foreach ($cases as $case) {
        expect($class::isValid($case['input']))->toBe($case['valid'])
            ->and($class::check($case['input'])?->value)->toBe($case['reason']);
    }
})->with([[Gtin8::class, 8, 37], [Gtin12::class, 12, 36], [Gtin13::class, 13, 42], [Gtin14::class, 14, 38]]);
