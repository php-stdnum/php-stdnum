<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Algorithm\Luhn;
use Stdnum\Tests\CA\Sin\TestVectors;

it('proves the existing Luhn primitive agrees with frozen SIN body parity and full-number congruence', function (string $value, int $sum, string $control): void {
    expect(TestVectors::bodySum(substr($value, 0, 8)))->toBe($sum)->and(TestVectors::fullSum($value))->toBe($sum + (int) $control)
        ->and(Luhn::checkDigit(substr($value, 0, 8)))->toBe((int) $control)->and(Luhn::isValid($value))->toBeTrue()
        ->and(Luhn::checksum($value))->toBe(0);
})->with(TestVectors::CHECKSUM);

it('distinguishes check-digit arithmetic from SIN-specific administrative placeholder policy', function (): void {
    expect(Luhn::isValid('000000000'))->toBeTrue()->and(Luhn::checkDigit('00000000'))->toBe(0);
});
