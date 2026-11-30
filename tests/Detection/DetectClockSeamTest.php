<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Detection\Detector;
use Stdnum\Detection\Scope;
use Stdnum\Iso;
use Stdnum\Stdnum;

/*
 * The clock seam of detect(): an injectable reference instant, read once per call.
 *
 * detect() had no way to be told "now": it read the wall clock inside every
 * date-bearing candidate — up to eleven reads in one call — so two calls a
 * millisecond apart across midnight could disagree about the same input, and a
 * caller could not pin the scan to a reference instant. detect() now accepts a
 * `?DateTimeImmutable $now`, resolves it ONCE, and threads that single instant to
 * every TemporalDetectable candidate.
 */

it('detect() exposes an injectable reference instant on both the facade and the detector', function (): void {
    expect((new ReflectionMethod(Stdnum::class, 'detect'))->getNumberOfParameters())->toBe(3)
        ->and((new ReflectionMethod(Detector::class, 'detect'))->getNumberOfParameters())->toBe(3)
        ->and((string) (new ReflectionMethod(Stdnum::class, 'detect'))->getParameters()[2]->getType())->toBe('?DateTimeImmutable');
});

it('detect() judges a date-bearing candidate against the injected instant, not the wall clock', function (): void {
    // The codice fiscale XQZKWY91D08F205J decodes to a 1991-04-08 birth date; it is
    // future — and therefore NOT a valid CF — for any reference before it. Pinning
    // `now` to 1990 must make detect() find nothing; pinning it after must find the
    // CF. Without the seam the scan used the real clock and could not be pinned.
    $cf = 'XQZKWY91D08F205J';
    $before = new DateTimeImmutable('1990-01-01', new DateTimeZone('UTC'));
    $after = new DateTimeImmutable('2026-01-01', new DateTimeZone('UTC'));

    expect(Stdnum::detect($cf, Scope::country(Iso::IT), $before)->isEmpty())->toBeTrue()
        ->and(Stdnum::detect($cf, Scope::country(Iso::IT), $after)->best()?->id)->toBe(\Stdnum\IT\CodiceFiscale\CodiceFiscale::class)
        // A scan is a pure function of the injected instant — deterministic, no
        // second clock read to disagree across a midnight.
        ->and(Stdnum::detect($cf, Scope::country(Iso::IT), $before)->isEmpty())
            ->toBe(Stdnum::detect($cf, Scope::country(Iso::IT), $before)->isEmpty());
});

it('a time-independent type is unaffected by the injected instant', function (): void {
    // A German VAT carries no date; detection must find it regardless of `now`.
    $de = 'DE891132456';
    $a = Stdnum::detect($de, Scope::country(Iso::DE), new DateTimeImmutable('1970-01-01', new DateTimeZone('UTC')));
    $b = Stdnum::detect($de, Scope::country(Iso::DE), new DateTimeImmutable('2200-01-01', new DateTimeZone('UTC')));

    expect($a->best()?->iso)->toBe(Iso::DE)
        ->and($b->best()?->iso)->toBe(Iso::DE);
});
