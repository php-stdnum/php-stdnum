<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use function Stdnum\Support\modDecimalString;

/*
 * The reference oracle is bcmath's arbitrary-precision bcmod() — an independent
 * implementation, so a bug in the digit-by-digit fold cannot hide behind a
 * same-algorithm expectation (RED-first, no common-mode error).
 */

it('reduces a decimal string modulo n, agreeing with arbitrary-precision bcmod', function (string $digits, int $mod): void {
    expect(modDecimalString($digits, $mod))->toBe((int) bcmod($digits, (string) $mod));
})->with([
    // Small values — also within a native int on every platform.
    'single digit' => ['7', 97],
    'below modulus' => ['96', 97],
    'equals modulus' => ['97', 97],
    'just over modulus' => ['98', 97],
    'zero' => ['0', 11],
    'leading zeros' => ['00042', 11],

    // Values that OVERFLOW a 32-bit int (> 2_147_483_647): the reason the helper
    // exists. A (int)-cast of these clamps to PHP_INT_MAX on 32-bit and corrupts
    // the modulo; the digit fold keeps every intermediate < n*10 and stays correct.
    'FR numeric-key intermediate (11 digits)' => ['70000000312', 97],
    'SK ten nines' => ['9999999999', 11],
    'SK divisible-by-11 sample' => ['2304769049', 11],
    '32-bit PHP_INT_MAX' => ['2147483647', 97],

    // Values that overflow even a 64-bit int (> 9_223_372_036_854_775_807).
    'twenty digits' => ['12345678901234567890', 97],
    'forty nines' => ['9999999999999999999999999999999999999999', 97],
    'sixty digits' => ['123456789012345678901234567890123456789012345678901234567890', 11],
]);

it('reproduces the FR numeric-key check exactly (key 73 for SIREN 700000003)', function (): void {
    // FR73700000003: (SIREN·100 + 12) mod 97 == key. SIREN.'12' = "70000000312".
    // Synthetic SIREN.
    expect(modDecimalString('70000000312', 97))->toBe(73);
});

it('reduces decimal strings for the full positive integer modulus range', function (): void {
    expect(modDecimalString('200', 29))->toBe((int) bcmod('200', '29', 0))
        ->and(modDecimalString('10', PHP_INT_MAX))->toBe(10);

    foreach ([intdiv(PHP_INT_MAX, 10) + 1, PHP_INT_MAX - 1, PHP_INT_MAX] as $modulus) {
        $mod = (string) $modulus;
        foreach ([-1, 0, 1, 2] as $offset) {
            $digits = bcadd($mod, (string) $offset, 0);
            expect(modDecimalString($digits, $modulus))->toBe((int) bcmod($digits, $mod, 0));
        }

        $digits = str_repeat('9876543210', 9);
        expect(modDecimalString($digits, $modulus))->toBe((int) bcmod($digits, $mod, 0));
    }
});

it('always returns a remainder in [0, mod)', function (string $digits, int $mod): void {
    $result = modDecimalString($digits, $mod);

    expect($result)->toBeGreaterThanOrEqual(0)->toBeLessThan($mod);
})->with([
    'long mod 97' => [str_repeat('9', 50), 97],
    'long mod 11' => [str_repeat('8', 50), 11],
    'long mod 23' => [str_repeat('7', 50), 23],
]);

it('agrees with the native integer modulo for values inside 64-bit range', function (int $value, int $mod): void {
    expect(modDecimalString((string) $value, $mod))->toBe($value % $mod);
})->with([
    [0, 97],
    [96, 97],
    [1234567, 97],
    [70000000312, 97],   // fits 64-bit, overflows 32-bit
    [9999999999, 11],
    [2304769049, 11],
]);

it('answers false when its functions file is probed as a class name, instead of declaring the function twice', function (): void {
    // src/Support/functions.php is loaded by Composer's autoload.files and also sits
    // under the PSR-4 prefix, so class_exists('Stdnum\Support\functions') made the
    // autoloader include it a second time and PHP stopped with "Cannot redeclare
    // function" — a fatal error no try/catch can intercept (PSR-4 §2.4:
    // an autoloader "MUST NOT raise errors of any level"). The probe runs in a
    // child process because, unfixed, it ends that process.
    $code = 'require '.var_export(dirname(__DIR__, 3).'/vendor/autoload.php', true).';'
        .' var_export(class_exists("Stdnum\\\\Support\\\\functions"));'
        .' echo " ", Stdnum\Support\modDecimalString("98", 97);';
    $proc = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $stdout = (string) stream_get_contents($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    expect(proc_close($proc))->toBe(0, $stderr)
        ->and($stdout)->toBe('false 1');
});

it('answers false in this process too when its functions file is probed as a class name', function (): void {
    // The child process above keeps a broken guard from ending the test runner, but
    // mutation testing cannot see into it. Composer declared the function before
    // Pest serves a mutant of this file, so only a later include runs the guard
    // under mutation testing -- this probe.
    expect(class_exists('Stdnum\Support\functions'))->toBeFalse()
        ->and(modDecimalString('98', 97))->toBe(1);
});

it('reduces the first decimal integer above PHP_INT_MAX at the digit-fold boundary', function (): void {
    $digits = bcadd((string) PHP_INT_MAX, '1', 0);
    $modulus = intdiv(PHP_INT_MAX, 10) + 1;

    expect(modDecimalString($digits, $modulus))->toBe((int) bcmod($digits, (string) $modulus, 0));
});

it('returns zero for an empty decimal string', function (): void {
    expect(modDecimalString('', 97))->toBe(0)
        ->and(modDecimalString('', PHP_INT_MAX))->toBe(0);
});

it('reduces twice a large power of ten modulo that power plus two', function (): void {
    $power = PHP_INT_SIZE >= 8 ? 1_000_000_000_000_000_000 : 1_000_000_000;
    $digits = (string) (2 * $power);
    $modulus = $power + 2;

    expect(modDecimalString($digits, $modulus))->toBe((int) bcmod($digits, (string) $modulus));
});
