<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\AU\Tfn;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

$cases = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/au-tfn.json');
$dataset = [];
foreach ($cases as $index => $case) {
    $dataset['au-tfn-row-'.$index] = [$case];
}

it('ships the complete independently frozen Australian TFN fixture population', function () use ($cases): void {
    expect($cases)->toHaveCount(107);
});

it('matches the structural TFN source corpus without claiming assignment or measured external-oracle execution', function (array $case): void {
    expect(Tfn::isValid($case['input']))->toBe($case['valid']);
    $reason = Tfn::check($case['input']);
    expect($reason instanceof BackedEnum ? $reason->value : null)->toBe($case['reason']);
    if ($case['valid']) {
        expect(Tfn::tryParse($case['input']))->toBeInstanceOf(Tfn::class);
    } else {
        expect(Tfn::tryParse($case['input']))->toBeNull();
    }
})->with($dataset);
