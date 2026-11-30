<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\IT\CodiceFiscale\CodiceFiscale;
use Stdnum\SE\Personnummer;
use Stdnum\SE\Samordningsnummer;

/*
 * The Swedish and Italian constructors resolve their temporal reference ONCE and
 * thread that single instant through every century/date decision, so a
 * construction is a pure function of the injected `$now` — it can never split two
 * candidate centuries across a New-Year midnight by reading the clock twice (as
 * they once did: SE\Personnummer 2-3 reads, SE\Samordningsnummer 3-4,
 * IT\CodiceFiscale 3).
 *
 * The read-COUNT itself is pinned by `phpstan-clock.neon` (Deterministic generation and time): one more read
 * in a constructor exceeds its seam's count and fails PHPStan if this threading
 * is reverted. These cases pin the observable
 * consequence: the injected instant, and only it, decides the century — shown by
 * a value whose resolution flips across a reference-year boundary.
 */

it('SE\Personnummer resolves the century purely from the injected instant', function (): void {
    // 500101-0015: year 50 resolves most-recent-non-future. 2050 is future in
    // 2026 (→ 1950) but past in 2060 (→ 2050). The injected instant decides, and
    // the result is stable for a fixed instant.
    $in2026 = new DateTimeImmutable('2026-01-01', new DateTimeZone('UTC'));
    $in2060 = new DateTimeImmutable('2060-01-01', new DateTimeZone('UTC'));

    expect(Personnummer::parse('500101-0015', now: $in2026)->value)->toBe('195001010015')
        ->and(Personnummer::parse('500101-0015', now: $in2060)->value)->toBe('205001010015')
        // Deterministic for a fixed instant — no second clock read to disagree.
        ->and(Personnummer::parse('500101-0015', now: $in2026)->value)
            ->toBe(Personnummer::parse('500101-0015', now: $in2026)->value);
});

it('SE\Samordningsnummer resolves the century purely from the injected instant', function (): void {
    // Same century-flip on the coordination number (day field +60: 01 → 61).
    $in2026 = new DateTimeImmutable('2026-01-01', new DateTimeZone('UTC'));
    $in2060 = new DateTimeImmutable('2060-01-01', new DateTimeZone('UTC'));

    $a = Samordningsnummer::tryParse('500161-0012', now: $in2026);
    $b = Samordningsnummer::tryParse('500161-0012', now: $in2060);

    expect($a)->not->toBeNull()
        ->and($b)->not->toBeNull()
        ->and(substr($a->value, 0, 4))->toBe('1950')
        ->and(substr($b->value, 0, 4))->toBe('2050');
});

it('IT\CodiceFiscale applies future-birth-date rule against the injected instant only', function (): void {
    // XQZKWY91D08F205J decodes to 1991-04-08 (2091 is future). It is valid once
    // that date has passed and future-invalid before it — decided by the injected
    // instant, never a wall-clock read.
    $cf = 'XQZKWY91D08F205J';

    expect(CodiceFiscale::isValid($cf, new DateTimeImmutable('2026-01-01', new DateTimeZone('UTC'))))->toBeTrue()
        ->and(CodiceFiscale::parse($cf, new DateTimeImmutable('2026-01-01', new DateTimeZone('UTC')))->getBirthDate()->format('Y-m-d'))->toBe('1991-04-08')
        ->and(CodiceFiscale::isValid($cf, new DateTimeImmutable('1990-01-01', new DateTimeZone('UTC'))))->toBeFalse();
});
