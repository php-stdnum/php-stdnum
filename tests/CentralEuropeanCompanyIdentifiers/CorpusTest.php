<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CZ\Ico;
use Stdnum\EE\Registrikood;
use Stdnum\GenericInvalidReason;
use Stdnum\SI\Maticna;
use Stdnum\Tests\Oracle\FixtureCorpusRunner;

it('replays the source adjudicated central European registry corpus', function (string $class, string $file, int $size): void {
    $path = __DIR__.'/../Oracle/fixtures/'.$file;
    expect(is_file($path))->toBeTrue();
    $rows = (new FixtureCorpusRunner())->load($path);
    expect($rows)->toHaveCount($size);
    foreach ($rows as $row) {
        $reason = $row['reason'] === null ? null : GenericInvalidReason::from($row['reason']);
        expect($class::isValid($row['input']))->toBe($row['valid'])
            ->and($class::check($row['input']))->toBe($reason);
    }
})->with([
    'Estonian registry code' => [Registrikood::class, 'ee-registrikood.json', 29],
    'Czech IČO' => [Ico::class, 'cz-ico.json', 24],
    'Slovenian matična' => [Maticna::class, 'si-maticna.json', 26],
]);
