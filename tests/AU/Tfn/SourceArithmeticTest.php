<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Tests\AU\Tfn\TestVectors;

it('checks every frozen nine-digit sum and control without invoking TFN production', function (string $value, int $body, int $control, int $full): void {
    expect(TestVectors::fullSum(substr($value, 0, 8)))->toBe($body)
        ->and(TestVectors::fullSum($value))->toBe($full)->and($full % 11)->toBe(0)
        ->and(TestVectors::decimalControls(substr($value, 0, 8)))->toBe([$control]);
})->with(TestVectors::CHECKSUM);

it('checks historical-width sum literals without padding or invoking TFN production', function (string $value, int $sum): void {
    expect(TestVectors::fullSum($value))->toBe($sum)->and($sum % 11)->toBe(0);
})->with(TestVectors::HISTORICAL_WIDTH);

it('proves direct positional width and decimal-control impossibility independently', function (): void {
    expect(TestVectors::fullSum('12345679'))->toBe(242)->and(TestVectors::fullSum('012345679'))->toBe(280)
        ->and(TestVectors::fullSum('00000013'))->toBe(33)->and(TestVectors::fullSum('000000013'))->toBe(39)
        ->and(TestVectors::fullSum('10000001'))->toBe(10)->and(TestVectors::decimalControls('10000001'))->toBe([])
        ->and(TestVectors::fullSum('000000000'))->toBe(0)->and(TestVectors::fullSum('00000000'))->toBe(0);
});

it('checks every presentation canonical and negative checksum literal independently', function (): void {
    foreach (TestVectors::PRESENTATION as [$input, $canonical, $mask, $separated]) {
        expect(str_replace(' ', '', trim($input, " \t\n\r\v\f")))->toBe($canonical)
            ->and(TestVectors::fullSum($canonical) % 11)->toBe(0)
            ->and(str_replace(' ', '', $separated))->toBe($canonical)
            ->and($mask)->toBe($canonical[0].str_repeat('*', strlen($canonical) - 2).substr($canonical, -1));
    }
    foreach (TestVectors::INVALID_CHECKSUM as $input) {
        expect(TestVectors::fullSum(str_replace(' ', '', $input)) % 11)->not->toBe(0);
    }
});
