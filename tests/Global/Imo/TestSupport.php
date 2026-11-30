<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

function imoNativeFixture(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['official'])->toBe(['7654329'])
        ->and($fixture['controls'])->toHaveCount(10)->and($fixture['positions'])->toHaveCount(60)
        ->and($fixture['boundaries'])->toHaveCount(5)->and($fixture['conflicting_illustration'])->toBe('8712345')
        ->and($fixture['conflicting_sum'])->toBe(128);

    return $fixture;
}

function imoIndependentControl(#[SensitiveParameter] string $body): int
{
    // Reverse cumulative sums: each character appears in the running sums,
    // then one extra copy supplies the final weights7,6,5,4,3,2.
    $running = 0;
    $total = 0;
    for ($position = 0; $position < 6; $position++) {
        $running += (int) $body[$position];
        $total += $running;
    }

    return ($total + $running) % 10;
}

function imoFakerFixture(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['algorithm'])->toBe('mulberry32')
        ->and($fixture['local_draws'])->toBe(6)->and($fixture['rows'])->toHaveCount(2008);

    return $fixture['rows'];
}
