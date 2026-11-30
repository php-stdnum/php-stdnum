<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Detection\Scope;
use Stdnum\Stdnum;

/*
 * Detection once handed the entire input to every type in scope; each
 * normalised its own copy, and a failing type interpolated the whole value into
 * an exception message. A 100 MB string became tens of copies plus diagnostics
 * and exhausted a 256 MB limit outright.
 *
 * The bound is applied before the loop, so nothing is allocated per type for
 * input that cannot be an identifier under any of them.
 */

it('returns nothing for absurdly long input instead of exhausting memory', function (int $length): void {
    $before = memory_get_usage();

    $result = Stdnum::detect(str_repeat('X', $length), Scope::everything());

    expect($result->all())->toBe([]);

    // The whole point is that cost does not scale with input length. Allow the
    // input string itself plus generous slack, but not the tens-of-copies
    // blow-up described above.
    expect(memory_get_usage() - $before)->toBeLessThan(4 * 1024 * 1024);
})->with([
    '10 KB' => [10_000],
    '1 MB' => [1_000_000],
    '10 MB' => [10_000_000],
]);

it('still detects a real number written with generous spacing', function (): void {
    // The bound must not refuse a plausible identifier. The longest registered
    // type is around 20 characters before separators.
    $spaced = '1 0 0 5 3 8 4 1 1';

    expect(Stdnum::detect($spaced, Scope::everything())->all())->not->toBeEmpty();
});

it('refuses a value that would validate once normalised when it exceeds the input bound', function (): void {
    // A string of X returns nothing whether or not the bound exists, so it proves
    // nothing about the bound. This value WOULD validate if it reached the
    // validators: an LT VAT number padded past 128 characters with spaces the
    // normaliser strips.
    $padded = str_repeat(' ', 200).'100538411';

    expect(strlen($padded))->toBeGreaterThan(128)
        ->and(Stdnum::detect($padded, Scope::everything())->all())->toBe([]);
});
