<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Figi;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays source first FIGI specimens and independent prefix control and lexical expectations', function (): void {
    expect(class_exists(Figi::class))->toBeTrue()
        ->and(is_file(__DIR__.'/fixtures/global-figi.json'))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/global-figi.json');
    expect($rows)->toHaveCount(18)->and(array_column($rows, 'input'))->toBe([
        'BBG000BLNQ16', 'NRG92C84SB39', 'KKG000000M81', 'BBG006FCL7J4', 'KKG000006F26',
        'BSG000000000', 'BMG000000003', 'GGG000000001', 'GBG000000002', 'GHG000000009', 'KYG000000007', 'VGG000000004',
        'YYGZZZZZZZZ2', 'BBG000000070', 'BBG000BLNQ10', 'BBG000BLNQ1', 'bbg000blnq16', 'BBG000BLNQA6',
    ]);
    foreach ($rows as $row) {
        expect(Figi::isValid($row['input']))->toBe($row['valid'])
            ->and(Figi::check($row['input'])?->value)->toBe($row['reason']);
    }
});
