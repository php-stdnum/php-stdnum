<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\DE\Wkn;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays source first WKN specimens and independent lexical and historical expectations', function (): void {
    expect(class_exists(Wkn::class))->toBeTrue()->and(is_file(__DIR__.'/fixtures/de-wkn.json'))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/de-wkn.json');
    expect($rows)->toHaveCount(18);
    foreach ($rows as $row) {
        expect(Wkn::isValid($row['input']))->toBe($row['valid'])
            ->and(Wkn::check($row['input'])?->value)->toBe($row['reason']);
    }
});
