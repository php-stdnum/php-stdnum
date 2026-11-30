<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\CZ\InvalidVatException;
use Stdnum\CZ\Vat;
use Stdnum\GenericInvalidReason;

/*
 * A Czech DIČ in the RČ (birth-number) form whose embedded RČ is an otherwise
 * valid date but carries the inadmissible nine-digit serial 000 must remap the
 * RČ's InvalidComponent to the VAT-level InvalidComponent — not to a checksum or
 * date error. This is exactly the "one type's rule imported into another's
 * exception" defect class the project fears most, and the remap arm was
 * reachable but untested. ČSSZ test 4: a nine-digit serial 000 is not assigned.
 */

it('remaps an embedded RČ serial-000 to the VAT InvalidComponent reason', function (): void {
    // 500101000: valid date 1950-01-01, nine-digit pre-1954 form, serial 000.
    $reason = null;
    $message = '';
    try {
        Vat::parse('500101000');
    } catch (InvalidVatException $e) {
        $reason = $e->reason;
        $message = $e->getMessage();
    }

    expect($reason)->toBe(GenericInvalidReason::InvalidComponent)
        ->and($message)->toContain('000');

    // The prefixed dispatch form resolves to the same reason.
    expect(Vat::check('CZ500101000'))->toBe(GenericInvalidReason::InvalidComponent);
});
