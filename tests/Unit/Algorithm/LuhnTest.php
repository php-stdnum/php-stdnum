<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Algorithm\Luhn;

it('validates standard Luhn numbers', function (string $number): void {
    expect(Luhn::isValid($number))->toBeTrue();
})->with([
    'Wikipedia example' => ['79927398713'],
    'Visa test card' => ['4111111111111111'],
    'Luhn-valid 16-digit' => ['1234567812345670'],
    'Partita IVA 70000000011' => ['70000000011'],
    'Partita IVA 12345670017' => ['12345670017'],
]);

it('rejects numbers with a wrong check digit', function (string $number): void {
    expect(Luhn::isValid($number))->toBeFalse();
})->with([
    '79927398714' => ['79927398714'],
    'Partita IVA bad check' => ['00115860950'],
]);

it('rejects empty and non-digit input (reusable guard)', function (): void {
    expect(Luhn::isValid(''))->toBeFalse()
        ->and(Luhn::isValid('12A4'))->toBeFalse()
        // The byte after '9' would contribute 10 and pass the checksum by itself.
        ->and(Luhn::isValid(':'))->toBeFalse()
        ->and(Luhn::isValid('IT70000000011'))->toBeFalse();
});

it('computes the check digit that completes a payload', function (string $payload, int $check): void {
    expect(Luhn::checkDigit($payload))->toBe($check);
})->with([
    '7992739871 -> 3' => ['7992739871', 3],
    '0011586095 -> 9' => ['0011586095', 9],
    '411111111111111 -> 1' => ['411111111111111', 1],
    '123456781234567 -> 0' => ['123456781234567', 0],
]);

it('round-trips: a payload plus its check digit is Luhn-valid', function (string $payload): void {
    $full = $payload.Luhn::checkDigit($payload);

    expect(Luhn::isValid($full))->toBeTrue();
})->with([
    ['0011586095'],
    ['7992739871'],
    ['9999999999'],
    ['0000000000'],
]);

it('is IT-agnostic — the same primitive validates a credit card unchanged', function (): void {
    // No Italian coupling: a Visa test PAN validates by the identical call.
    expect(Luhn::isValid('4111111111111111'))->toBeTrue()
        ->and(Luhn::isValid('4111111111111112'))->toBeFalse();
});
