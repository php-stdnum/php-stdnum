<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\PL\Pesel\Pesel;
use Stdnum\RO\Cnp\Cnp;

/*
 * A birth date is a civil calendar date, at the public surface.
 *
 * The unit tests for `Support\BirthDate` and `Support\Fake` pin the mechanism;
 * these pin the promise a caller actually relies on — that an identifier
 * generated for a given birth date encodes *that* date, and that one bearing
 * today's date validates today. Both were broken for every caller outside UTC,
 * and neither was covered, because the support tests only ever passed UTC.
 *
 * A birth date is a civil calendar date (PESEL register description; OUG 97/2005
 * art. 14). Passing one through a timezone conversion changes which day it is.
 */

$zones = ['UTC', '+03:00', '+14:00', 'Europe/Warsaw', 'Europe/Bucharest', 'America/New_York', '-11:00'];

it('PESEL encodes exactly the birth date requested, from any timezone', function (string $zone): void {
    $requested = new DateTimeImmutable('1988-07-15 00:00:00', new DateTimeZone($zone));

    $pesel = Pesel::fake(birthDate: $requested, seed: 42);

    expect($pesel->getBirthDate()->format('Y-m-d'))->toBe('1988-07-15');
})->with($zones);

it('CNP encodes exactly the birth date requested, from any timezone', function (string $zone): void {
    $requested = new DateTimeImmutable('1988-07-15 00:00:00', new DateTimeZone($zone));

    $cnp = Cnp::fake(birthDate: $requested, seed: 42);

    expect($cnp->getBirthDate()->format('Y-m-d'))->toBe('1988-07-15');
})->with($zones);

it('validates an identifier bearing today in the caller timezone', function (string $zone): void {
    // 00:30 local: in a UTC-positive zone this instant is still yesterday in UTC.
    // A newly issued identifier carrying today's local date must validate.
    $now = new DateTimeImmutable('2026-06-15 00:30:00', new DateTimeZone($zone));
    $today = new DateTimeImmutable('2026-06-15 00:00:00', new DateTimeZone($zone));

    $pesel = Pesel::fake(birthDate: $today, seed: 7, now: $now);
    $cnp = Cnp::fake(birthDate: $today, seed: 7, now: $now);

    expect(Pesel::isValid($pesel->value(), now: $now))->toBeTrue()
        ->and(Cnp::isValid($cnp->value(), now: $now))->toBeTrue()
        ->and($pesel->getBirthDate()->format('Y-m-d'))->toBe('2026-06-15')
        ->and($cnp->getBirthDate()->format('Y-m-d'))->toBe('2026-06-15');
})->with($zones);
