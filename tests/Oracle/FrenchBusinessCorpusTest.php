<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\FR\Siren;
use Stdnum\FR\Siret;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays the independent French business vectors without an executed external oracle claim', function (): void {
    foreach (['siren' => [Siren::class, 29], 'siret' => [Siret::class, 195]] as $name => [$class, $count]) {
        $cases = (new FixtureCorpusRunner())->load(__DIR__.'/fixtures/fr-'.$name.'.json');
        expect($cases)->toHaveCount($count);
        foreach ($cases as $case) {
            expect($class::isValid($case['input']))->toBe($case['valid'])
                ->and($class::check($case['input'])?->value)->toBe($case['reason']);
        }
    }
});
