<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Ismn;
use Stdnum\Global\IsmnFormat;

it('accepts two bounded first party publisher observations separately from structural specimens', function (): void {
    $data = json_decode(file_get_contents(__DIR__.'/observed-publications.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($data['schema_version'])->toBe(1)->and($data['observations'])->toHaveCount(2)
        ->and(array_column($data['observations'], 'ismn'))->toBe(['9790201898001', '9790201809717']);
    foreach ($data['observations'] as $row) {
        $sum = 0;
        foreach (str_split($row['ismn']) as $position => $digit) {
            $sum += (int) $digit * ($position % 2 === 0 ? 1 : 3);
        }
        expect($sum % 10)->toBe(0)->and(Ismn::parse($row['printed'])->compact())->toBe($row['ismn'])
            ->and(Ismn::parse($row['ismn'])->format(IsmnFormat::Separated))->toBe($row['printed']);
    }
});
