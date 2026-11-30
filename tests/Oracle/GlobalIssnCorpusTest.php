<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Issn;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays every source-adjudicated ISSN row without an assignment or external-oracle claim', function (): void {
    expect(class_exists(Issn::class))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/global-issn.json');
    expect($rows)->toHaveCount(97);
    foreach ($rows as $row) {
        expect(Issn::isValid($row['input']))->toBe($row['valid'])
            ->and(Issn::check($row['input'])?->value)->toBe($row['reason']);
    }
});
