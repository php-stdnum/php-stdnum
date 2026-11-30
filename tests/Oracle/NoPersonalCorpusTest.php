<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\NO\DNummer;
use Stdnum\NO\Fodselsnummer;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('ships the complete selected source-derived Norwegian personal fixture populations', function (string $file, int $count): void {
    expect((new FixtureCorpusRunner())->load(__DIR__.'/fixtures/'.$file))->toHaveCount($count);
})->with([['no-fodselsnummer.json', 52], ['no-dnummer.json', 60]]);

$dataset = [];
foreach (['no-fodselsnummer.json' => Fodselsnummer::class, 'no-dnummer.json' => DNummer::class] as $file => $class) {
    foreach ((new FixtureCorpusRunner())->load(__DIR__.'/fixtures/'.$file) as $index => $case) {
        $dataset[$file.'-row-'.$index] = [$class, $case];
    }
}

it('matches the independently frozen Norwegian structural source corpus without an issuance or oracle-execution claim', function (string $class, array $case): void {
    expect($class::isValid($case['input']))->toBe($case['valid']);
    $reason = $class::check($case['input']);
    expect($reason instanceof BackedEnum ? $reason->value : null)->toBe($case['reason']);
    if ($case['valid']) {
        expect($class::parse($case['input'])->compact())->toBe($case['input']);
    } else {
        expect($class::tryParse($case['input']))->toBeNull();
    }
})->with($dataset);
