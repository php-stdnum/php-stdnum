<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CA\Sin;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

$cases = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/ca-sin.json');
$dataset = [];
foreach ($cases as $index => $case) {
    $dataset['ca-sin-row-'.$index] = [$case];
}

it('ships the complete independently frozen Canadian SIN fixture population', function () use ($cases): void {
    expect($cases)->toHaveCount(102);
});

it('matches the structural SIN source corpus without claiming assignment or measured external-oracle execution', function (array $case): void {
    expect(Sin::isValid($case['input']))->toBe($case['valid']);
    $reason = Sin::check($case['input']);
    expect($reason instanceof BackedEnum ? $reason->value : null)->toBe($case['reason']);
    if ($case['valid']) {
        expect(Sin::tryParse($case['input']))->toBeInstanceOf(Sin::class);
    } else {
        expect(Sin::tryParse($case['input']))->toBeNull();
    }
})->with($dataset);
