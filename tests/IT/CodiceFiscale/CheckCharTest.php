<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\IT\CodiceFiscale\Internal\CheckChar;

it('reproduces the published example check character (XQZKWY91D08F205 -> J)', function (): void {
    expect(CheckChar::compute('XQZKWY91D08F205'))->toBe('J');
});

it('computes the documented check characters', function (string $first15, string $expected): void {
    expect(CheckChar::compute($first15))->toBe($expected);
})->with([
    'published DG TAXUD sample' => ['DMLPRY77D15H501', 'F'],   // DMLPRY77D15H501F, FS-TIN v7.00 (Italy)
    'constructed base' => ['XQZKWY91D08F205', 'J'],            // XQZKWY91D08F205J
    'synthetic Genova' => ['RSSMRA84C12D969', 'N'],    // RSSMRA84C12D969N (Rossi Mario)
    'omocodia F20R' => ['XQZKWY91D08F20R', 'E'],       // digit slot holds a letter (omocodia)
    'omocodia F2L5' => ['XQZKWY91D08F2L5', 'U'],       // L substitutes 0 in a Belfiore digit
]);

it('validates a full 16-char code against its trailing check character', function (): void {
    expect(CheckChar::validate('XQZKWY91D08F205J'))->toBeTrue()
        ->and(CheckChar::validate('RSSMRA84C12D969N'))->toBeTrue();
});

it('rejects a code whose trailing check character is wrong', function (): void {
    // Correct is ...J; every other letter must fail.
    expect(CheckChar::validate('XQZKWY91D08F205K'))->toBeFalse()
        ->and(CheckChar::validate('XQZKWY91D08F205A'))->toBeFalse();
});

it('rejects a non-16-length string outright', function (): void {
    expect(CheckChar::validate('XQZKWY91D08F205'))->toBeFalse()   // 15
        ->and(CheckChar::validate('XQZKWY91D08F205JX'))->toBeFalse(); // 17
});
