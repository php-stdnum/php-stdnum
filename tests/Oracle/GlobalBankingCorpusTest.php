<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Bic;
use Stdnum\Global\Iban;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays the complete independently expected banking corpus without an external-oracle or assignment claim', function (string $file, string $class, int $expected): void {
    expect(class_exists($class))->toBeTrue();
    $cases = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/'.$file);
    expect($cases)->toHaveCount($expected);
    foreach ($cases as $case) {
        expect($class::isValid($case['input']))->toBe($case['valid'])
            ->and($class::check($case['input'])?->value)->toBe($case['reason']);
    }
})->with([
    ['global-iban.json', Iban::class, 576],
    ['global-bic.json', Bic::class, 52],
]);
