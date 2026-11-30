<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BE\InvalidRrnException;
use Stdnum\BE\Rrn;
use Stdnum\BE\RrnFormat;
use Stdnum\Contract\BranchCorroborated;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Tests\BE\Rrn\TestVectors;

$now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

it('validates RRN synthetics across both century conventions and unknown-date forms', function (string $rrn) use ($now): void {
    expect(Rrn::isValid($rrn, $now))->toBeTrue()
        ->and(Rrn::check($rrn, $now))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes dots, dashes and whitespace', function (string $input, string $canonical): void {
    $rrn = Rrn::parse($input);

    expect($rrn->value())->toBe($canonical)
        ->and($rrn->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a checksum that matches neither century as InvalidChecksum', function (string $rrn) use ($now): void {
    expect(Rrn::check($rrn, $now))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('rejects a wrong length as InvalidLength', function (string $rrn): void {
    expect(Rrn::check($rrn))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a non-digit, empty or all-zero value as InvalidFormat', function (string $rrn): void {
    expect(Rrn::check($rrn))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects an out-of-scope component (month>12 / BIS offset form, or an unassignable counter) as InvalidComponent', function (string $rrn) use ($now): void {
    expect(Rrn::check($rrn, $now))->toBe(GenericInvalidReason::InvalidComponent);
})->with(TestVectors::INVALID_COMPONENT);

it('rejects a future resolved birth date as InvalidDate (future-birth-date rule)', function (string $rrn) use ($now): void {
    expect(Rrn::check($rrn, $now))->toBe(GenericInvalidReason::InvalidDate);
})->with(TestVectors::INVALID_DATE);

it('implements the core contracts and exposes value/compact', function (): void {
    $rrn = new Rrn('85073051927');

    expect($rrn)->toBeInstanceOf(Validator::class)
        ->and($rrn)->toBeInstanceOf(Formattable::class)
        ->and($rrn)->toBeInstanceOf(Detectable::class)
        ->and($rrn->value())->toBe('85073051927')
        ->and($rrn->compact())->toBe('85073051927')
        ->and((string) $rrn)->toBe('85073051927')
        ->and($rrn->jsonSerialize())->toBe('85073051927');
});

it('corroborates the checksum and the embedded date', function (): void {
    expect(Rrn::corroboration())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate]);
});

it('drops EmbeddedDate for an incomplete-date form — credits only what it validated', function () use ($now): void {
    // A complete calendar date clears both dimensions; an unknown month or day
    // (encoded 00) is accepted on the year + a future lower-bound alone, so no full
    // birth date was proven and the permissive branch corroborates the checksum only.
    expect(new Rrn('85073051927', $now))->toBeInstanceOf(BranchCorroborated::class)
        ->and((new Rrn('85073051927', $now))->corroborations())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate]) // complete
        ->and((new Rrn('50000103317', $now))->corroborations())->toBe([Corroboration::Checksum])  // MM=00
        ->and((new Rrn('85070000682', $now))->corroborations())->toBe([Corroboration::Checksum])  // DD=00
        ->and((new Rrn('40000031738', $now))->corroborations())->toBe([Corroboration::Checksum]); // MM=00 DD=00
});

it('formats raw / masked / separated', function (): void {
    $rrn = new Rrn('85073051927');

    expect($rrn->format())->toBe('85073051927')
        ->and($rrn->format(RrnFormat::Raw))->toBe('85073051927')
        ->and($rrn->format(RrnFormat::Masked))->toBe('******519.27')
        ->and($rrn->format(RrnFormat::Separated))->toBe('85.07.30-519.27');
});

it('resolves the century from the checksum (1900s vs 2000s convention)', function () use ($now): void {
    // Same YYMMDD+serial, the check digits alone select the century.
    expect(Rrn::isValid('85073051927', $now))->toBeTrue()   // 1985
        ->and(Rrn::isValid('17073091575', $now))->toBeTrue(); // 2017 (prepend 2)
});

it('parse throws the typed reason and tryParse returns null on invalid', function (): void {
    expect(fn () => Rrn::parse('12345678901'))->toThrow(InvalidRrnException::class);
    expect(Rrn::tryParse('12345678901'))->toBeNull();

    $reason = null;
    try {
        Rrn::parse('12345678901');
    } catch (InvalidRrnException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('rejects a checksum-valid BIS-shaped number by scope, not by weakening RRN rules', function () use ($now): void {
    // The NISS/INSZ union is RRN *or* BIS. A BIS number encodes its month with a
    // +20/+40 offset (month > 12) and is a distinct identifier this class does not
    // model. Both probes have a valid mod-97 key — they reach and fail the month
    // check — so they are refused as InvalidComponent by SCOPE, which is the
    // correct verdict for an RRN validator, not a false negative.
    expect(Rrn::check('99323103410', $now))->toBe(GenericInvalidReason::InvalidComponent)  // month 32 = day+20
        ->and(Rrn::check('99523103354', $now))->toBe(GenericInvalidReason::InvalidComponent); // month 52 = day+40
});

it('is registered as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    $person = array_column(Registry::byKind(Kind::Person), 'class');
    $tax = array_column(Registry::byKind(Kind::Tax), 'class');

    expect($person)->toContain(Rrn::class)
        ->and($tax)->toContain(Rrn::class);
});

it('is distinct from the BE enterprise VAT number', function (): void {
    Registry::flush();

    $be = array_column(Registry::byIso(Stdnum\Iso::BE), 'class');

    expect($be)->toContain(Rrn::class)
        ->and($be)->toContain(Stdnum\BE\Vat::class);
});
