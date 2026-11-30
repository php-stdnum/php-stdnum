<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Support\Mod97Complement;

/*
 * The reference oracle is arbitrary-precision bcmod() — an independent
 * implementation — so a bug in the complement cannot hide behind a same-algorithm
 * expectation (RED-first, no common-mode error). The one anchor is a real issued
 * identifier: Belgian enterprise number 0403201185 has body 04032011 and the
 * authority-published control 85.
 */

it('computes 97 − (body mod 97), agreeing with arbitrary-precision bcmod', function (string $body): void {
    expect(Mod97Complement::of($body))->toBe(97 - (int) bcmod($body, '97'));
})->with([
    'zero (remainder 0 → 97)' => ['0'],
    'one (remainder 1 → 96)' => ['1'],
    'remainder 96 → 1' => ['96'],
    'equals modulus (remainder 0 → 97)' => ['97'],
    'just over (remainder 1 → 96)' => ['98'],
    'BE VAT body 04032011' => ['04032011'],
    'FR NIR 13-digit body (overflows 32-bit)' => ['1850578006048'],
    'body over 64-bit' => ['123456789012345678901234567890'],
]);

it('reproduces the real Belgian enterprise-number control (0403201185 → 85)', function (): void {
    expect(Mod97Complement::of('04032011'))->toBe(85);
});

it('always returns a value in 1..97 (never 0)', function (string $body): void {
    $c = Mod97Complement::of($body);

    expect($c)->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual(97);
})->with([
    'all zeros' => ['00000000'],
    'forty nines' => [str_repeat('9', 40)],
    'sample body' => ['5738291056'],
]);
