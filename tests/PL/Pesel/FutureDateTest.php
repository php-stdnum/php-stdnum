<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\PL\Pesel\Pesel;
use Stdnum\Tests\PL\Pesel\TestVectors;

it('rejects a future birth date as InvalidDate at a fixed now (future-birth-date rule)', function (): void {
    // FUTURE_DATED decodes to 2110-01-02 (a valid 2100s-band PESEL).
    $now = new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));

    expect(Pesel::isValid(TestVectors::FUTURE_DATED, $now))->toBeFalse()
        ->and(Pesel::check(TestVectors::FUTURE_DATED, $now))->toBe(GenericInvalidReason::InvalidDate);
});

it('rejects a future-dated PESEL by default, with no now argument (future-birth-date rule active in production)', function (): void {
    // Production path: the caller omits now, so it resolves to the current time
    // and the future-date guard must still fire — not be inert unless now is
    // explicitly injected. 2110 is future for decades.
    expect(Pesel::isValid(TestVectors::FUTURE_DATED))->toBeFalse()
        ->and(Pesel::check(TestVectors::FUTURE_DATED))->toBe(GenericInvalidReason::InvalidDate);
});

it('accepts the same PESEL once now has passed its birth date (now-gated, not absolute)', function (): void {
    $now = new DateTimeImmutable(TestVectors::NOW_FAR_FUTURE_ISO, new DateTimeZone('UTC'));

    expect(Pesel::isValid(TestVectors::FUTURE_DATED, $now))->toBeTrue();
});
