<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\BranchCorroborated;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\SK\InvalidRcException;
use Stdnum\SK\Rc;
use Stdnum\SK\RcFormat;
use Stdnum\Tests\SK\Rc\TestVectors;

$now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

it('validates RČ synthetics (9- and 10-digit forms)', function (string $rc) use ($now): void {
    expect(Rc::isValid($rc, $now))->toBeTrue()
        ->and(Rc::check($rc, $now))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes the slash separator and whitespace', function (string $input, string $canonical): void {
    $rc = Rc::parse($input);

    expect($rc->value())->toBe($canonical)
        ->and($rc->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a wrong mod-11 check digit as InvalidChecksum', function (string $rc) use ($now): void {
    expect(Rc::check($rc, $now))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('rejects a wrong length (incl. post-1953 9-digit) as InvalidLength', function (string $rc) use ($now): void {
    expect(Rc::check($rc, $now))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a non-digit as InvalidFormat', function (string $rc): void {
    expect(Rc::check($rc))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a non-calendar or future date as InvalidDate', function (string $rc) use ($now): void {
    expect(Rc::check($rc, $now))->toBe(GenericInvalidReason::InvalidDate);
})->with(TestVectors::INVALID_DATE);

it('diverges from Czech policy per Act 301/1995 §2', function () use ($now): void {
    // Slovakia has no +20 band, so month 21 / 71 are rejected (as InvalidDate);
    // §2 is silent on a 000 serial, so it is accepted — the opposite of CZ\Rc.
    expect(Rc::check('0421010007', $now))->toBe(GenericInvalidReason::InvalidDate)
        ->and(Rc::check('0471010023', $now))->toBe(GenericInvalidReason::InvalidDate)
        ->and(Rc::isValid('535101000', $now))->toBeTrue()
        ->and(Stdnum\CZ\Rc::isValid('0421010007', $now))->toBeTrue()
        ->and(Stdnum\CZ\Rc::isValid('535101000', $now))->toBeFalse();
});

it('implements the core contracts and exposes value/compact', function () use ($now): void {
    $rc = new Rc('7103194175', $now);

    expect($rc)->toBeInstanceOf(Validator::class)
        ->and($rc)->toBeInstanceOf(Formattable::class)
        ->and($rc)->toBeInstanceOf(Detectable::class)
        ->and($rc)->toBeInstanceOf(BranchCorroborated::class)
        ->and($rc->value())->toBe('7103194175')
        ->and($rc->compact())->toBe('7103194175')
        ->and((string) $rc)->toBe('7103194175')
        ->and($rc->jsonSerialize())->toBe('7103194175');
});

it('corroborates checksum + date for a 10-digit RČ, date only for a 9-digit', function () use ($now): void {
    expect(Rc::corroboration())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate])
        ->and((new Rc('7103194175', $now))->corroborations())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate])
        ->and((new Rc('991231581', $now))->corroborations())->toBe([Corroboration::EmbeddedDate]);
});

it('formats raw / masked / separated', function () use ($now): void {
    $rc = new Rc('7103194175', $now);

    expect($rc->format())->toBe('7103194175')
        ->and($rc->format(RcFormat::Raw))->toBe('7103194175')
        ->and($rc->format(RcFormat::Masked))->toBe('******4175')
        ->and($rc->format(RcFormat::Separated))->toBe('710319/4175');
});

it('parse throws the typed reason and tryParse returns null on invalid', function () use ($now): void {
    expect(fn () => Rc::parse('7103194176', $now))->toThrow(InvalidRcException::class);
    expect(Rc::tryParse('7103194176', $now))->toBeNull();

    $reason = null;
    try {
        Rc::parse('7103194176', $now);
    } catch (InvalidRcException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('is registered as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    $person = array_column(Registry::byKind(Kind::Person), 'class');
    $tax = array_column(Registry::byKind(Kind::Tax), 'class');

    expect($person)->toContain(Rc::class)
        ->and($tax)->toContain(Rc::class);
});

it('is distinct from the SK VAT number', function (): void {
    Registry::flush();

    $sk = array_column(Registry::byIso(Stdnum\Iso::SK), 'class');

    expect($sk)->toContain(Rc::class)
        ->and($sk)->toContain(Stdnum\SK\Vat::class);
});

it('shares the Czechoslovak birth-number helper with the Czech RČ (identical scheme)', function () use ($now): void {
    // The Slovak and Czech RČ are the same Czechoslovak scheme, so the same
    // synthetic validates identically under both.
    expect(Rc::isValid('7103194175', $now))->toBe(Stdnum\CZ\Rc::isValid('7103194175', $now))
        ->and(Rc::parse('7103194175', $now)->value())->toBe(Stdnum\CZ\Rc::parse('7103194175', $now)->value());
});
