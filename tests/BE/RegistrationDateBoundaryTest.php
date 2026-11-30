<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BE\Bis;
use Stdnum\BE\Rrn;
use Stdnum\Contract\Corroboration;

it('uses the earliest possible birth date for incomplete Belgian registrations', function (string $class, string $input, string $date): void {
    // Synthetic 1998 bodies with counter 123 and the 1900s mod-97 control (see docs/reference/be.md#be-bis-provenance).
    $first = new DateTimeImmutable($date);
    expect($class::isValid($input, now: $first->modify('-1 day')))->toBeFalse()
        ->and($class::tryParse($input, now: $first)?->corroborations())->toBe([Corroboration::Checksum]);
})->with([
    [Rrn::class, '98000012392', '1998-01-01 UTC'], // Unknown month and day.
    [Rrn::class, '98020012309', '1998-02-01 UTC'], // February is known, so February 1 is the lower bound.
    [Bis::class, '98400012381', '1998-01-01 UTC'], // Known sex, unknown month and day.
    [Bis::class, '98400112351', '1998-01-01 UTC'], // No month, incremented day field after exhaustion.
]);

it('recognises the first complete birth date and checks the whole day', function (string $class, string $first, string $next, string $nextMonth): void {
    $now = new DateTimeImmutable('1998-01-01 UTC');
    expect($class::tryParse($first, now: $now)?->corroborations())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate])
        ->and($class::isValid($next, now: $now))->toBeFalse()
        ->and($class::isValid($nextMonth, now: $now))->toBeFalse();
})->with([
    [Rrn::class, '98010112369', '98010212339', '98020112376'],
    [Bis::class, '98410112358', '98410212328', '98420112365'],
]);

it('accepts December at the end of the unknown-sex BIS month band', function (): void {
    expect(Bis::tryParse('98320912346', now: new DateTimeImmutable('1998-12-09 UTC'))?->corroborations())
        ->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate]);
});
