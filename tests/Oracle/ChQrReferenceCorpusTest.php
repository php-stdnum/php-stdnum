<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CH\QrReference;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays source adjudicated standard QR References without asserting historical ESR parity', function (): void {
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/ch-qrreference.json');
    expect($rows)->toHaveCount(365);
    foreach ($rows as $row) {
        expect(QrReference::isValid($row['input']))->toBe($row['valid'])
            ->and(QrReference::check($row['input'])?->value)->toBe($row['reason']);
    }
});
