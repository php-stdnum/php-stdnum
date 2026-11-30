<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Support\BelgianNationalNumber;

/*
 * The century the mod-97 control selects (Royal Decree of 8 February 1991,
 * Art. 4, and its 13 October 1998 amendment). Vectors are constructed from the
 * published 97-complement over the first nine digits, computed independently
 * (never via the validator): the pre-2000 convention hashes the nine digits, the
 * post-2000 convention prepends a `2`. The **exact** century is asserted here, so
 * a drift of ±1 is caught — the callers rarely observe it, because they store the
 * input, not the decoded year, and 1899/1900/1901 are all non-leap.
 */

it('resolves the pre-2000 convention to century 1900', function (string $eleven): void {
    expect(BelgianNationalNumber::resolveCentury($eleven))->toBe(1900);
})->with([
    '040229001 + control 03 (1904-02-29)' => ['04022900103'],
    '000101001 + control 73 (1900-01-01)' => ['00010100173'],
]);

it('resolves the post-2000 (2-prefixed) convention to century 2000', function (string $eleven): void {
    expect(BelgianNationalNumber::resolveCentury($eleven))->toBe(2000);
})->with([
    '000229001 + control 45 (2000-02-29)' => ['00022900145'],
    '010101002 + control 25 (2001-01-01)' => ['01010100225'],
]);

it('returns null when the control matches neither convention', function (): void {
    // Same first nine as the 1900 vector, but a control (00) that is neither
    // complement — 03 for the pre-2000 nor 32 for the post-2000 convention.
    expect(BelgianNationalNumber::resolveCentury('04022900100'))->toBeNull();
});
