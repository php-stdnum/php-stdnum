<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Algorithm\Iso7064Mod11_10;

it('validates numbers with a correct ISO 7064 Mod 11,10 check digit', function (string $number): void {
    expect(Iso7064Mod11_10::isValid($number))->toBeTrue();
})->with([
    'constructed 230943' => ['230943'],
    'constructed, leading zeros 007938919365' => ['007938919365'],
    'German VAT 135792460' => ['135792460'],
]);

it('rejects numbers with a wrong check digit', function (string $number): void {
    expect(Iso7064Mod11_10::isValid($number))->toBeFalse();
})->with([
    '135792468' => ['135792468'],
    '230944' => ['230944'],
]);

it('rejects empty and non-digit input', function (): void {
    expect(Iso7064Mod11_10::isValid(''))->toBeFalse()
        ->and(Iso7064Mod11_10::isValid('12A4'))->toBeFalse()
        // Without the digit guard, ASCII 59 contributes 11 and produces the valid residue 1.
        ->and(Iso7064Mod11_10::isValid(';'))->toBeFalse();
});

it('computes the check digit that completes a payload', function (string $payload, int $check): void {
    expect(Iso7064Mod11_10::checkDigit($payload))->toBe($check);
})->with([
    // A single digit leaves that digit as the running checksum. These exercise
    // the zero substitution and both ends of the final mod-10 complement.
    'zero residue' => ['0', 2],
    'one residue' => ['1', 9],
    'negative nine before normalization' => ['5', 1],
    '23094 -> 3' => ['23094', 3],
    '00793891936 -> 5' => ['00793891936', 5],
    '13579246 -> 0 (German VAT)' => ['13579246', 0],
    '12345678 -> 8' => ['12345678', 8],
    '10000000 -> 8' => ['10000000', 8],
]);

it('round-trips: a payload plus its check digit validates', function (string $payload): void {
    $full = $payload.Iso7064Mod11_10::checkDigit($payload);

    expect(Iso7064Mod11_10::isValid($full))->toBeTrue();
})->with([
    ['13579246'],
    ['23094'],
    ['00000000'],
    ['99999999'],
]);

it('is country-agnostic — the same primitive serves any Mod 11,10 number', function (): void {
    // German VAT reuses the identical calls; no DE coupling.
    expect(Iso7064Mod11_10::isValid('135792460'))->toBeTrue()
        ->and(Iso7064Mod11_10::isValid('135792461'))->toBeFalse();
});
