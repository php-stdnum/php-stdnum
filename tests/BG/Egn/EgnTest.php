<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\BG\Egn;
use Stdnum\BG\EgnFormat;
use Stdnum\BG\InvalidEgnException;
use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Tests\BG\Egn\TestVectors;

$now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

it('validates EGN synthetics across the century encodings', function (string $egn) use ($now): void {
    expect(Egn::isValid($egn, $now))->toBeTrue()
        ->and(Egn::check($egn, $now))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes whitespace, dots and dashes', function (string $input, string $canonical): void {
    $egn = Egn::parse($input);

    expect($egn->value())->toBe($canonical)
        ->and($egn->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a wrong check digit as InvalidChecksum', function (string $egn) use ($now): void {
    expect(Egn::check($egn, $now))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('rejects a wrong length as InvalidLength', function (string $egn): void {
    expect(Egn::check($egn))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a non-digit value as InvalidFormat', function (string $egn): void {
    expect(Egn::check($egn))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a non-calendar or future date as InvalidDate', function (string $egn) use ($now): void {
    expect(Egn::check($egn, $now))->toBe(GenericInvalidReason::InvalidDate);
})->with(TestVectors::INVALID_DATE);

it('implements the core contracts and exposes value/compact', function () use ($now): void {
    $egn = new Egn('8032050938', $now);

    expect($egn)->toBeInstanceOf(Validator::class)
        ->and($egn)->toBeInstanceOf(Formattable::class)
        ->and($egn)->toBeInstanceOf(Detectable::class)
        ->and($egn->value())->toBe('8032050938')
        ->and($egn->compact())->toBe('8032050938')
        ->and((string) $egn)->toBe('8032050938')
        ->and($egn->jsonSerialize())->toBe('8032050938');
});

it('corroborates the checksum and the embedded date', function (): void {
    expect(Egn::corroboration())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate]);
});

it('formats raw / masked / separated', function () use ($now): void {
    $egn = new Egn('8032050938', $now);

    expect($egn->format())->toBe('8032050938')
        ->and($egn->format(EgnFormat::Raw))->toBe('8032050938')
        ->and($egn->format(EgnFormat::Masked))->toBe('******0938')
        ->and($egn->format(EgnFormat::Separated))->toBe('803205-0938');
});

it('rejects a future resolved birth date as InvalidDate (future-birth-date rule)', function () use ($now): void {
    expect(Egn::check('7542015571', $now))->toBe(GenericInvalidReason::InvalidDate);  // 2075-02-01
});

it('parse throws the typed reason and tryParse returns null on invalid', function () use ($now): void {
    expect(fn () => Egn::parse('8032050937', $now))->toThrow(InvalidEgnException::class);
    expect(Egn::tryParse('8032050937', $now))->toBeNull();

    $reason = null;
    try {
        Egn::parse('8032050937', $now);
    } catch (InvalidEgnException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('is registered as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    $person = array_column(Registry::byKind(Kind::Person), 'class');
    $tax = array_column(Registry::byKind(Kind::Tax), 'class');

    expect($person)->toContain(Egn::class)
        ->and($tax)->toContain(Egn::class);
});

it('is distinct from the BG VAT number', function (): void {
    Registry::flush();

    $bg = array_column(Registry::byIso(Stdnum\Iso::BG), 'class');

    expect($bg)->toContain(Egn::class)
        ->and($bg)->toContain(Stdnum\BG\Vat::class);
});

it('points a rejected ЛНЧ at the right type instead of a bare date error', function () use ($now): void {
    // 8599123450 is a synthetic ЛНЧ (foreigner's number): month field 99 is no ЕГН
    // date, so Egn rejects it InvalidDate — but it passes the PNF checksum, so
    // BG\Vat accepts it. The failure reason must NAME BG\Vat so the caller is not
    // left thinking a real, library-accepted identifier is merely a typo.
    $lnch = '8599123450';

    $reason = null;
    $message = '';
    try {
        Egn::parse($lnch, $now);
    } catch (InvalidEgnException $e) {
        $reason = $e->reason;
        $message = $e->getMessage();
    }

    expect($reason)->toBe(GenericInvalidReason::InvalidDate)
        ->and($message)->toContain('BG\Vat')
        ->and(Stdnum\BG\Vat::isValid($lnch, $now))->toBeTrue(); // the same number validates as a VAT-form ЛНЧ
});

it('treats the NSI annex examples dated in the future as future dates', function (string $egn, string $date): void {
    // НСИ Приложение 6 (RGP/OPAK 2014) prints these as worked examples of the
    // arithmetic. They are not issued numbers: future-birth-date rule rejects each one until its
    // date and accepts it from then on (docs/reference/bg.md#bg-egn-provenance).
    $on = new DateTimeImmutable($date, new DateTimeZone('UTC'));

    expect(Egn::check($egn, now: $on->modify('-1 day')))->toBe(GenericInvalidReason::InvalidDate)
        ->and(Egn::check($egn, now: $on))->toBeNull();
})->with([
    'man, 01.12.2075' => ['7552010005', '2075-12-01'],
    'woman, 01.12.2075' => ['7552011038', '2075-12-01'],
    'woman, 01.01.2081' => ['8141010016', '2081-01-01'],
]);
