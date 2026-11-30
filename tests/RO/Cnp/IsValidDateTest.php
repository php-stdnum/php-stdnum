<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\RO\Cnp\Cnp;

/*
 * Cnp::isValidDate() had only its false/future path tested; its true path and
 * its malformed-input format guard were reachable but untested, asymmetric with
 * its three sibling granular validators which are each tested both ways. The
 * specimen is a committed algorithm-constructed valid CNP (1985-03-14).
 */

it('returns true for a valid CNP', function (): void {
    expect(Cnp::isValidDate('1850314011238'))->toBeTrue();
});

it('returns false via the format guard before the date is parsed', function (): void {
    // A short input the date parser also rejects...
    expect(Cnp::isValidDate('123'))->toBeFalse();

    // ...and a 13-character input whose leading digits form a valid date but
    // whose trailing character is non-numeric: the date parser would accept the
    // date fields, so only the format guard rejects it — pinning that the guard
    // runs *before* the parse (a removed guard would wrongly return true here).
    expect(Cnp::isValidDate('185031401123X'))->toBeFalse();
});
