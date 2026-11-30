<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Algorithm\Weighted;

it('computes a plain positional sum', function (): void {
    expect(Weighted::sum('123', [1, 1, 1]))->toBe(6);
});

it('applies each positional weight', function (): void {
    // 1*2 + 2*3 + 3*4 = 20
    expect(Weighted::sum('123', [2, 3, 4]))->toBe(20);
});

it('reads only the first count(weights) digits, ignoring the rest', function (): void {
    // Only '1' and '2' are weighted; '3456789' is ignored.
    expect(Weighted::sum('123456789', [1, 1]))->toBe(3);
});

it('returns zero for an empty weight vector', function (): void {
    expect(Weighted::sum('123', []))->toBe(0);
});

it('returns the raw sum without applying any modulus (mechanism, not policy)', function (): void {
    // A 12-digit RO CNP prefix (270092542669) with the CNP weight vector sums to
    // 287, far above the mod-11 the caller applies afterward — the primitive does
    // not reduce it.
    expect(Weighted::sum('270092542669', [2, 7, 9, 1, 4, 6, 3, 5, 8, 2, 7, 9]))->toBe(287);
});

it('reproduces the RO CNP weighted sum (287 -> mod 11 -> check 1)', function (): void {
    // 270092542669 is a valid CNP prefix (checksum digit 1); it exercises the
    // sum→mod-11 pipeline independently of any faker output.
    $sum = Weighted::sum('270092542669', [2, 7, 9, 1, 4, 6, 3, 5, 8, 2, 7, 9]);

    expect($sum)->toBe(287)
        ->and($sum % 11)->toBe(1); // 287 % 11 = 1 -> the prefix's CNP check digit
});

it('reproduces the PL PESEL weighted sum (171 -> 10-minus mod 10 -> check 9)', function (): void {
    // First 10 digits of the synthetic PESEL 55030148659 (tests/PL/Pesel/TestVectors.php).
    $sum = Weighted::sum('5503014865', [1, 3, 7, 9, 1, 3, 7, 9, 1, 3]);

    expect($sum)->toBe(171)
        ->and((10 - $sum % 10) % 10)->toBe(9); // matches its check digit
});
