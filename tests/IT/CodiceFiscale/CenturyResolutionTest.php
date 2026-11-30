<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\IT\CodiceFiscale\CodiceFiscale;
use Stdnum\Tests\IT\CodiceFiscale\TestVectors;

/*
 * A Codice Fiscale encodes only a two-digit year with no century marker (unlike
 * RO's S-digit and PL's month-offset, which DO encode the century). Every
 * two-digit year therefore has a valid past reading, so the validator must
 * resolve to the most recent non-future century and must never reject a
 * resolvable year via future-birth-date rule.
 */

function centuryNow(): DateTimeImmutable
{
    return new DateTimeImmutable(TestVectors::NOW_REFERENCE_ISO, new DateTimeZone('UTC'));
}

it('resolves a just-future two-digit year to the previous century and validates', function (): void {
    [$cf, $date] = TestVectors::NEXT_YEAR_RESOLVES_PAST; // year 27 -> 1927

    expect(CodiceFiscale::isValid($cf, centuryNow()))->toBeTrue()
        ->and((new CodiceFiscale($cf, centuryNow()))->getBirthDate()->format('Y-m-d'))->toBe($date);
});

it('resolves the within-current-year future-month edge to the previous century (no future-birth-date rule reject)', function (): void {
    // year 26 + Dec 25, now = 2026-06-15: 2026-12-25 is future, so resolve 1926.
    [$cf, $date] = TestVectors::CURRENT_YEAR_FUTURE_MONTH;

    expect(CodiceFiscale::isValid($cf, centuryNow()))->toBeTrue()
        ->and(CodiceFiscale::check($cf, centuryNow()))->toBeNull()
        ->and((new CodiceFiscale($cf, centuryNow()))->getBirthDate()->format('Y-m-d'))->toBe($date);
});

it('keeps the current-century reading when it is a valid past date', function (): void {
    // year 26 + Jan 15 <= now: 2026-01-15 is past, so keep the most recent (2026).
    [$cf, $date] = TestVectors::CURRENT_YEAR_PAST_MONTH;

    expect(CodiceFiscale::isValid($cf, centuryNow()))->toBeTrue()
        ->and((new CodiceFiscale($cf, centuryNow()))->getBirthDate()->format('Y-m-d'))->toBe($date);
});

it('still resolves the published example to 1991', function (): void {
    expect((new CodiceFiscale('XQZKWY91D08F205J', centuryNow()))->getBirthDate()->format('Y-m-d'))->toBe('1991-04-08');
});

it('still rejects a genuinely impossible calendar date (resolution does not mask it)', function (): void {
    // Apr 31 is impossible in every century, so it stays InvalidDate.
    expect(CodiceFiscale::check(TestVectors::INVALID_DATE, centuryNow()))->toBe(GenericInvalidReason::InvalidDate);
});
