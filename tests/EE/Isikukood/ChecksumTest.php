<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\EE\Isikukood;
use Stdnum\GenericInvalidReason;
use Stdnum\Tests\EE\Isikukood\TestVectors;

it('accepts only the independently calculated control at each checksum branch and date or serial seam', function (string $body, int $control): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

    // All ten alternatives are checked against a fixed, independently authored
    // expectation. No production checksum helper computes an expected value.
    for ($candidate = 0; $candidate <= 9; $candidate++) {
        expect(Isikukood::check($body.$candidate, $now))->toBe(
            $candidate === $control ? null : GenericInvalidReason::InvalidChecksum,
        );
    }

    $canonical = $body.$control;
    expect(Isikukood::isValid($canonical, $now))->toBeTrue()
        ->and(Isikukood::parse($canonical, $now)->value())->toBe($canonical);
})->with(TestVectors::CHECKSUM);

it('preserves calendar and future-date precedence for independently controlled synthetic dates', function (string $body, int $control): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

    // A correct control cannot legitimise an impossible or future date; a wrong
    // control must not hide the earlier date failure either.
    expect(Isikukood::check($body.$control, $now))->toBe(GenericInvalidReason::InvalidDate)
        ->and(Isikukood::check($body.(($control + 1) % 10), $now))->toBe(GenericInvalidReason::InvalidDate);
})->with([
    '1900-is-not-leap' => ['3000229001', 1], // S1=89, S2=123
    'February30-is-not-a-date' => ['5000230001', 1], // S1=34, S2=56
    'tomorrow-is-future' => ['5260616001', 7], // S1=106, S2=160
]);

it('keeps the control constant when the reference civil date crosses midnight in different zones', function (): void {
    // Synthetic 2026-06-16 with S1=106 -> 7. Its checksum never depends on now.
    $value = '52606160017';
    $todayLocally = new DateTimeImmutable('2026-06-16T00:01:00+14:00');
    $tomorrowLocally = new DateTimeImmutable('2026-06-15T23:59:00-12:00');

    expect(Isikukood::check($value, $todayLocally))->toBeNull()
        ->and(Isikukood::check($value, $tomorrowLocally))->toBe(GenericInvalidReason::InvalidDate)
        ->and(Isikukood::check('52606160018', $todayLocally))->toBe(GenericInvalidReason::InvalidChecksum);
});
