<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\GenericInvalidReason;
use Stdnum\SE\Personnummer;

/*
 * The `+` centenarian marker's *failure* path was untested — every shipped `+`
 * vector was a positive case. This is the failure side of the once-fixed `+`
 * double-century bug: a `+`-marked short-form value whose date is valid in the
 * recent century but not once the marker pushes it a further century back must be
 * rejected as InvalidDate.
 */

it('rejects a + centenarian personnummer whose further-back century makes Feb-29 non-leap', function (): void {
    $now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

    // 000229 reads as 2000-02-29 (2000 IS a leap year) for a '-' number, but the
    // '+' marker pushes the century back to 1900, which is NOT a leap year, so
    // Feb-29 is not a real date and the centenarian date check returns null.
    expect(Personnummer::check('000229+1234', $now))->toBe(GenericInvalidReason::InvalidDate);

    // Control: the same digits with '-' resolve to leap-year 2000 and reach the
    // checksum (they fail there, not on the date) — proving the rejection above
    // is specifically the centenarian branch, not a blanket Feb-29 reject.
    expect(Personnummer::check('000229-1234', $now))->not->toBe(GenericInvalidReason::InvalidDate);
});
