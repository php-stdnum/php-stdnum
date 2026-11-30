<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

function iso6346NativeFixture(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/native.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['official'])->toBe(['BICU1234565', 'ABZU0012343', 'ZEPU0037255'])
        ->and($fixture['owners'])->toHaveCount(78)->and($fixture['serials'])->toHaveCount(60)
        ->and($fixture['categories'])->toHaveCount(3)->and($fixture['controls'])->toHaveCount(10)
        ->and($fixture['remainders'])->toHaveCount(11)->and($fixture['boundaries'])->toHaveCount(5);

    return $fixture;
}

function iso6346IndependentRemainder(#[SensitiveParameter] string $body): int
{
    // Reverse Horner evaluation and a rank formula, independent of the builder's table and positional products.
    $residue = 0;
    for ($position = 9; $position >= 0; $position--) {
        $character = $body[$position];
        if ($character >= 'A' && $character <= 'Z') {
            $rank = ord($character) - 55;
            $value = $rank + intdiv($rank - 1, 10);
        } else {
            $value = (int) $character;
        }
        $residue = ($residue * 2 + $value) % 11;
    }

    return $residue;
}

function iso6346FakerFixture(): array
{
    $fixture = json_decode(file_get_contents(__DIR__.'/faker.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    expect($fixture['schema_version'])->toBe(1)->and($fixture['algorithm'])->toBe('mulberry32')
        ->and($fixture['local_draws'])->toBe(10)->and($fixture['rows'])->toHaveCount(2008);

    return $fixture['rows'];
}
