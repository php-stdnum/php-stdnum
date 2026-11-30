<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Support\IrishReferenceCheck;

it('computes the Irish reference check letter in the TAXUD Table 21 examples', function (string $body, string $suffix, string $expected): void {
    expect(IrishReferenceCheck::letter($body, $suffix))->toBe($expected);
})->with([
    'existing seven-digit body' => ['1234567', '', 'T'],
    'W has the same published contribution as absence' => ['1234567', 'W', 'T'],
    'zero residue maps to W' => ['1234577', '', 'W'],
    'weight nine for trailing A' => ['1234577', 'A', 'I'],
]);

it('returns W when every positional and trailing contribution is zero', function (): void {
    expect(IrishReferenceCheck::letterForValue('0000000', 0))->toBe('W');
});
