<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\RO\Cnp\Internal\Checksum;
use Stdnum\Tests\RO\Cnp\TestVectors;

it('computes the documented checksum digit for known valid CNPs', function (string $cnp): void {
    $expected = (int) $cnp[12];
    expect(Checksum::compute(substr($cnp, 0, 12)))->toBe($expected);
})->with(array_values(TestVectors::VALID_CNPS));

it('validates true for every valid CNP', function (string $cnp): void {
    expect(Checksum::validate($cnp))->toBeTrue();
})->with(array_values(TestVectors::VALID_CNPS));

it('rejects a CNP with a single-digit checksum mutation', function (): void {
    $cnp = TestVectors::INVALID_CNPS['invalid_checksum'][0]['value'];
    expect(Checksum::validate($cnp))->toBeFalse();
});

it('rejects strings that are not 13 characters long', function (): void {
    // A trailing digit cannot turn a correctly checked 13-digit prefix into a valid candidate.
    expect(Checksum::validate(TestVectors::VALID_CNPS['S=1 M 1985 Alba 01'].'0'))->toBeFalse();
    expect(Checksum::validate('123'))->toBeFalse();
    expect(Checksum::validate('12345678901234'))->toBeFalse();
});

it('returns 1 when the remainder is 10 (special case)', function (): void {
    // Pick a 12-digit prefix whose checksum-sum mod 11 = 10.
    // Brute-search small numeric prefix to find one.
    for ($i = 100000000000; $i < 100000001000; $i++) {
        $prefix = (string) $i;
        $weights = [2, 7, 9, 1, 4, 6, 3, 5, 8, 2, 7, 9];
        $sum = 0;
        for ($j = 0; $j < 12; $j++) {
            $sum += ((int) $prefix[$j]) * $weights[$j];
        }
        if ($sum % 11 === 10) {
            expect(Checksum::compute($prefix))->toBe(1);

            return;
        }
    }
    throw new RuntimeException('No 12-digit prefix produced remainder 10 in the searched range.');
});
