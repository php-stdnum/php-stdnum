<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\PL\Pesel\Internal\Checksum;
use Stdnum\Tests\PL\Pesel\TestVectors;

it('reproduces the check digit of every published example', function (string $pesel): void {
    // The cited anchors must round-trip through the spec formula before the
    // implementation is trusted (weights [1,3,7,9,1,3,7,9,1,3]; (10-sum%10)%10).
    expect(Checksum::compute(substr($pesel, 0, 10)))->toBe((int) $pesel[10])
        ->and(Checksum::validate($pesel))->toBeTrue();
})->with(array_column(TestVectors::ANCHORS, 0));

it('computes the documented weighted sums', function (): void {
    // 55030148659: Σ = 171, (10 - 171%10) % 10 = 9.
    expect(Checksum::compute('5503014865'))->toBe(9);
    // 55030172850: Σ = 140, (10 - 140%10) % 10 = 0 (the wrap edge).
    expect(Checksum::compute('5503017285'))->toBe(0);
});

it('accepts the sum%10==0 -> check digit 0 wrap', function (): void {
    expect(Checksum::validate(TestVectors::CHECK_DIGIT_ZERO))->toBeTrue()
        ->and((int) TestVectors::CHECK_DIGIT_ZERO[10])->toBe(0);
});

it('rejects a flipped check digit', function (): void {
    foreach (TestVectors::INVALID_CHECKSUM as $bad) {
        expect(Checksum::validate($bad))->toBeFalse();
    }
});
