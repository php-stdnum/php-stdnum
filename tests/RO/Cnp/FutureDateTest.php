<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\RO\Cnp\Cnp;
use Stdnum\RO\Cnp\Enum\InvalidCnpReason;
use Stdnum\RO\Cnp\Exception\InvalidCnpException;

// Synthetic (faker-generated), checksum-valid CNP whose birth date is
// 2099-06-15 — in the future relative to the 2026 reference. No real person.
const FUTURE_DATED_CNP = '6990615015271';

it('rejects a birth date strictly after now with InvalidDate (future-birth-date rule)', function (): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

    expect(Cnp::isValid(FUTURE_DATED_CNP, now: $now))->toBeFalse();
    expect(Cnp::isValidDate(FUTURE_DATED_CNP, now: $now))->toBeFalse();

    $reason = null;
    try {
        Cnp::parse(FUTURE_DATED_CNP, now: $now);
    } catch (InvalidCnpException $e) {
        $reason = $e->reason;
    }

    expect($reason)->toBe(InvalidCnpReason::InvalidDate);
});

it('rejects a future-dated CNP by default, with no now argument (future-birth-date rule active in production)', function (): void {
    // Production path: the caller omits `now`, so it must resolve to the
    // current time and the future-date guard must still fire — the check must
    // NOT be inert unless a `now` is explicitly injected. FUTURE_DATED_CNP is
    // dob 2099-06-15 (the maximum year a CNP can encode), future for decades.
    expect(Cnp::isValid(FUTURE_DATED_CNP))->toBeFalse();
    expect(Cnp::isValidDate(FUTURE_DATED_CNP))->toBeFalse();

    $reason = null;
    try {
        Cnp::parse(FUTURE_DATED_CNP);
    } catch (InvalidCnpException $e) {
        $reason = $e->reason;
    }

    expect($reason)->toBe(InvalidCnpReason::InvalidDate);
});

it('accepts the same CNP once now has passed its birth date (now-gated, not absolute)', function (): void {
    $now = new DateTimeImmutable('2100-01-01', new DateTimeZone('UTC'));

    expect(Cnp::isValid(FUTURE_DATED_CNP, now: $now))->toBeTrue();
});
