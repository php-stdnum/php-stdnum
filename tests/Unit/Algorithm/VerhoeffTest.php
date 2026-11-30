<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Algorithm\Verhoeff;

it('validates known-good Verhoeff numbers', function (string $number): void {
    expect(Verhoeff::isValid($number))->toBeTrue();
})->with([
    'Wikipedia example 236->2363' => ['2363'],
    'LU base 18931201057' => ['189312010572'],
    'LU base 20010101348' => ['200101013481'],
    'LU base 20000229617' => ['200002296179'],
    'LU base 19991231999' => ['199912319998'],
]);

it('rejects a wrong check digit', function (string $number): void {
    expect(Verhoeff::isValid($number))->toBeFalse();
})->with([
    '2364' => ['2364'],
    '189312010571' => ['189312010571'],
]);

it('detects single-digit errors and adjacent transpositions', function (): void {
    // The two commonest human mistakes — exactly what Verhoeff adds over Luhn.
    expect(Verhoeff::isValid('189312010572'))->toBeTrue()          // baseline valid
        ->and(Verhoeff::isValid('189312010582'))->toBeFalse()      // single digit 7->8
        ->and(Verhoeff::isValid('819312010572'))->toBeFalse();     // leading 18 transposed to 81
});

it('rejects empty and non-digit input (reusable guard)', function (): void {
    expect(Verhoeff::isValid(''))->toBeFalse()
        ->and(Verhoeff::isValid('12A4'))->toBeFalse()
        ->and(Verhoeff::isValid('2363 '))->toBeFalse();
});

it('rejects bytes either side of the ASCII digits without emitting a PHP warning', function (): void {
    $warnings = [];
    $previous = set_error_handler(static function (int $level, string $message, string $file, int $line) use (&$warnings, &$previous): bool {
        if ($level === E_WARNING) {
            $warnings[] = $message;
        }

        // Keep the runner's own diagnostic handling active for every event.
        return $previous !== null && $previous($level, $message, $file, $line) !== false;
    });
    try {
        $below = Verhoeff::isValid('/');
        $above = Verhoeff::isValid(':');
    } finally {
        restore_error_handler();
    }

    expect($below)->toBeFalse()
        ->and($above)->toBeFalse()
        ->and($warnings)->toBe([]);
});

it('computes the check digit that completes a payload', function (string $payload, int $check): void {
    expect(Verhoeff::checkDigit($payload))->toBe($check);
})->with([
    '236 -> 3' => ['236', 3],
    '18931201057 -> 2' => ['18931201057', 2],
    '20010101348 -> 1' => ['20010101348', 1],
    '19991231999 -> 8' => ['19991231999', 8],
]);

it('round-trips: a payload plus its check digit is Verhoeff-valid', function (string $payload): void {
    $full = $payload.Verhoeff::checkDigit($payload);

    expect(Verhoeff::isValid($full))->toBeTrue();
})->with([
    ['18931201057'],
    ['20000229617'],
    ['9999999999'],
    ['0000000000'],
]);
