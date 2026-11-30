<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BE\InvalidOgmVcsException;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;
use Stdnum\Postal\Internal\NumericPostalCode;
use Stdnum\Postal\PostalFormat;

it('preserves the positions of digits and the single requested postal separator', function (): void {
    expect(class_exists(NumericPostalCode::class))->toBeTrue();
    expect(NumericPostalCode::digits('00950', 5, InvalidOgmVcsException::class))->toBe('00950')
        ->and(NumericPostalCode::digits('00-950', 5, InvalidOgmVcsException::class, 2))->toBe('00950')
        ->and(NumericPostalCode::digits('100 00', 5, InvalidOgmVcsException::class, 3, ' '))->toBe('10000')
        ->and(NumericPostalCode::format('00950', PostalFormat::Raw, 2))->toBe('00950')
        ->and(NumericPostalCode::format('00950', PostalFormat::Separated, 2))->toBe('00-950')
        ->and(NumericPostalCode::format('10000', PostalFormat::Separated, 3, ' '))->toBe('100 00')
        ->and(NumericPostalCode::format('0612', PostalFormat::Separated))->toBe('0612')
        ->and(NumericPostalCode::format('00950', PostalFormat::Masked, 2))->toBe('*****');
});

it('preserves the requested exception type and guard order for numeric postal inputs', function (): void {
    expect(class_exists(NumericPostalCode::class))->toBeTrue();
    foreach ([
        ['', GenericInvalidReason::InvalidFormat],
        ['4A', GenericInvalidReason::InvalidFormat],
        ['22--333', GenericInvalidReason::InvalidFormat],
        ['22-33', GenericInvalidReason::InvalidFormat],
        ['2-2333', GenericInvalidReason::InvalidFormat],
        ['223-33', GenericInvalidReason::InvalidFormat],
        ['22 333', GenericInvalidReason::InvalidFormat],
        ['22-3-3', GenericInvalidReason::InvalidFormat],
        ['0', GenericInvalidReason::InvalidLength],
        [str_repeat('9', 128), GenericInvalidReason::InvalidLength],
        [str_repeat('!', 129), InputRejection::TooLarge],
    ] as [$input, $reason]) {
        try {
            NumericPostalCode::digits($input, 5, InvalidOgmVcsException::class, 2);
            test()->fail('A malformed input was accepted.');
        } catch (InvalidOgmVcsException $exception) {
            expect($exception->reason)->toBe($reason);
        }
    }
});
