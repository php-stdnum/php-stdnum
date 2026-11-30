<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Global\Internal\IswcFaker;
use Stdnum\Global\Iswc;
use Stdnum\Support\Random;

it('reaches both exact positive ISWC Faker endpoints in a supplemental regression', function (): void {
    // These expectations supplement the original pre-code seed population.
    $fixture = json_decode(file_get_contents(__DIR__.'/endpoints.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['work_range'])->toBe([1, 999999999])
        ->and($fixture['rows'])->toHaveCount(2)
        ->and(array_column($fixture['rows'], 'seed'))->toBe([2463401483, 3543772583])
        ->and(array_column($fixture['rows'], 'first_u32'))->toBe([0, 4294967295]);
    foreach ($fixture['rows'] as $row) {
        $random = new Random($row['seed']);
        expect($random->nextFloat())->toBe((float) ($row['first_u32'] / 4294967296));
        $value = Iswc::fake(seed: $row['seed'])->compact();
        expect($value)->toBe($row['iswc'])->and(substr($value, 1, 9))->toBe($row['body'])
            ->and($value[10])->toBe($row['control'])
            ->and(IswcFaker::build(new Random($row['seed'])))->toBe($row['iswc'])
            ->and(Iswc::fake(seed: $row['seed'] - 4294967296, now: null)->compact())->toBe($row['iswc']);
        // Complete-code aggregate is independent of the production completion helper.
        $sum = 1 + (int) $value[10];
        for ($position = 1; $position <= 9; $position++) {
            $sum += $position * (int) $value[$position];
        }
        expect($sum)->toBe($row['complete_sum'])->and($sum % 10)->toBe(0);
    }
});
