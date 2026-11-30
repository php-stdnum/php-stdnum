<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Formattable;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\PL\Pesel\Enum\PeselFormat;
use Stdnum\PL\Pesel\Exception\InvalidPeselException;
use Stdnum\PL\Pesel\Pesel;
use Stdnum\Tests\PL\Pesel\TestVectors;

function farFuture(): DateTimeImmutable
{
    return new DateTimeImmutable(TestVectors::NOW_FAR_FUTURE_ISO, new DateTimeZone('UTC'));
}

it('validates the published examples with no now argument', function (string $pesel): void {
    // All published anchors are past dates (1955, 1902), so the production
    // default path (now omitted) accepts them.
    expect(Pesel::isValid($pesel))->toBeTrue()
        ->and(Pesel::check($pesel))->toBeNull();
})->with(array_column(TestVectors::ANCHORS, 0));

it('validates a synthetic PESEL in every century band', function (string $pesel): void {
    // Evaluated at the far-future reference so the 2100s/2200s bands are past
    // and validate independently of the future-date guard.
    expect(Pesel::isValid($pesel, farFuture()))->toBeTrue()
        ->and(Pesel::check($pesel, farFuture()))->toBeNull();
})->with(array_column(TestVectors::VALID_BY_BAND, 0));

it('accepts the sum%10==0 -> check digit 0 wrap and a leap-2000 Feb 29', function (): void {
    expect(Pesel::isValid(TestVectors::CHECK_DIGIT_ZERO))->toBeTrue()
        ->and(Pesel::isValid(TestVectors::LEAP_2000_FEB29))->toBeTrue();
});

it('rejects wrong length as InvalidLength', function (string $pesel): void {
    expect(Pesel::check($pesel, farFuture()))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects non-digit input as InvalidFormat', function (string $pesel): void {
    expect(Pesel::check($pesel, farFuture()))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('strips whitespace so a PESEL re-ingests its own format(Separated) output', function (string $input, string $canonical): void {
    expect(Pesel::parse($input, farFuture())->value())->toBe($canonical);
})->with(TestVectors::WHITESPACE_ROUNDTRIP);

it('round-trips format(Separated) for a freshly faked PESEL', function (): void {
    $pesel = Pesel::fake(seed: 24680);

    expect(Pesel::parse($pesel->format(PeselFormat::Separated))->value())->toBe($pesel->value());
});

it('rejects impossible or undecodable dates as InvalidDate', function (string $pesel): void {
    expect(Pesel::check($pesel, farFuture()))->toBe(GenericInvalidReason::InvalidDate);
})->with(TestVectors::INVALID_DATE);

it('rejects a bad check digit as InvalidChecksum', function (string $pesel): void {
    expect(Pesel::check($pesel, farFuture()))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('implements the core contracts and exposes value/compact/serial/check-digit', function (): void {
    $pesel = new Pesel('55030148659');

    expect($pesel)->toBeInstanceOf(Validator::class)
        ->and($pesel)->toBeInstanceOf(Formattable::class)
        ->and($pesel->value())->toBe('55030148659')
        ->and($pesel->compact())->toBe('55030148659')       // identity: fixed 11 digits
        ->and($pesel->getSerialNumber())->toBe(486)         // digits 7-9: "486"
        ->and($pesel->getCheckDigit())->toBe(9)
        ->and((string) $pesel)->toBe('55030148659')
        ->and($pesel->jsonSerialize())->toBe('55030148659');
});

it('formats raw / masked / separated', function (): void {
    $pesel = new Pesel('55030148659');

    expect($pesel->format())->toBe('55030148659')
        ->and($pesel->format(PeselFormat::Raw))->toBe('55030148659')
        ->and($pesel->format(PeselFormat::Masked))->toBe('55*******59')
        ->and($pesel->format(PeselFormat::Separated))->toBe('55 03 01 486 5 9');
});

it('parse throws with the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Pesel::parse('00000000000'))->toThrow(InvalidPeselException::class);
    expect(Pesel::tryParse('00000000000'))->toBeNull();

    $reason = null;
    try {
        Pesel::parse(TestVectors::INVALID_CHECKSUM[0], farFuture());
    } catch (InvalidPeselException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('preserves the PESEL date failure description with and without a more specific cause', function (): void {
    expect(InvalidPeselException::invalidDate('')->getMessage())->toBe('PESEL has an invalid birth date.')
        ->and(InvalidPeselException::invalidDate('', 'Invalid calendar day.')->getMessage())
        ->toBe('PESEL has an invalid birth date. Invalid calendar day.');
});
