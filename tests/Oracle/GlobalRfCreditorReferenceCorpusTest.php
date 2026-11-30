<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\RfCreditorReference;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays independently source adjudicated RF specimens without claiming external oracle parity', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/global-rfcreditorreference.json');
    expect($rows)->toHaveCount(162);
    foreach ($rows as $row) {
        expect(RfCreditorReference::isValid($row['input']))->toBe($row['valid'])
            ->and(RfCreditorReference::check($row['input'])?->value)->toBe($row['reason']);
    }
});
