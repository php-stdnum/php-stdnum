<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Isbn10;
use Stdnum\Global\Isbn13;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays the complete source-adjudicated ISBN examples without an allocation or external-oracle claim', function (int $width, string $class, int $size): void {
    expect(class_exists($class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/global-isbn'.$width.'.json');
    expect($rows)->toHaveCount($size);
    foreach ($rows as $row) {
        expect($class::isValid($row['input']))->toBe($row['valid'])->and($class::check($row['input'])?->value)->toBe($row['reason']);
    }
})->with([[10, Isbn10::class, 82], [13, Isbn13::class, 86]]);
