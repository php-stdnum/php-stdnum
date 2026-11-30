<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\Validator;
use Stdnum\EE\InvalidIsikukoodException;
use Stdnum\EE\Isikukood;
use Stdnum\EE\IsikukoodFormat;
use Stdnum\GenericInvalidReason;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\Tests\EE\Isikukood\TestVectors;

$now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

it('validates isikukood synthetics across the century encodings', function (string $ik) use ($now): void {
    expect(Isikukood::isValid($ik, $now))->toBeTrue()
        ->and(Isikukood::check($ik, $now))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes surrounding and internal whitespace', function (string $input, string $canonical): void {
    $ik = Isikukood::parse($input);

    expect($ik->value())->toBe($canonical)
        ->and($ik->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a wrong check digit as InvalidChecksum', function (string $ik) use ($now): void {
    expect(Isikukood::check($ik, $now))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('rejects a wrong length as InvalidLength', function (string $ik): void {
    expect(Isikukood::check($ik))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a non-digit value as InvalidFormat', function (string $ik): void {
    expect(Isikukood::check($ik))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a leading digit outside 1-6 as InvalidComponent', function (string $ik) use ($now): void {
    expect(Isikukood::check($ik, $now))->toBe(GenericInvalidReason::InvalidComponent);
})->with(TestVectors::INVALID_COMPONENT);

it('rejects a non-calendar or future date as InvalidDate', function (string $ik) use ($now): void {
    expect(Isikukood::check($ik, $now))->toBe(GenericInvalidReason::InvalidDate);
})->with(TestVectors::INVALID_DATE);

it('implements the core contracts and exposes value/compact', function () use ($now): void {
    $ik = new Isikukood('36805287350', $now);

    expect($ik)->toBeInstanceOf(Validator::class)
        ->and($ik)->toBeInstanceOf(Formattable::class)
        ->and($ik)->toBeInstanceOf(Detectable::class)
        ->and($ik->value())->toBe('36805287350')
        ->and($ik->compact())->toBe('36805287350')
        ->and((string) $ik)->toBe('36805287350')
        ->and($ik->jsonSerialize())->toBe('36805287350');
});

it('corroborates the checksum and the embedded date', function (): void {
    expect(Isikukood::corroboration())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate]);
});

it('formats raw / masked', function () use ($now): void {
    $ik = new Isikukood('36805287350', $now);

    expect($ik->format())->toBe('36805287350')
        ->and($ik->format(IsikukoodFormat::Raw))->toBe('36805287350')
        ->and($ik->format(IsikukoodFormat::Masked))->toBe('3******7350');
});

it('rejects a leading 7 or 8 as InvalidComponent, at any reference instant', function (string $code) use ($now): void {
    // The regulation in force ("Isikukoodide moodustamise ja andmise kord", RT I,
    // 19.11.2025, 3, § 4) gives the first digit meanings 1–6 only; 7 and 8 name no
    // century. Both values carry a correct check digit, so only the first digit
    // decides — including after 2100, where reading them as 2100s dates would
    // accept them.
    $after2100 = new DateTimeImmutable('2100-06-01', new DateTimeZone('UTC'));

    expect(Isikukood::check($code, $now))->toBe(GenericInvalidReason::InvalidComponent)
        ->and(Isikukood::check($code, $after2100))->toBe(GenericInvalidReason::InvalidComponent);
})->with(['70001010008', '80001010009']);

it('describes the six permitted leading digits without changing the invalid-component contract', function (string $code): void {
    $reference = new DateTimeImmutable('2150-01-01', new DateTimeZone('UTC'));
    $input = " \t".$code."\n";

    foreach (['constructor', 'parse'] as $entryPoint) {
        $exception = null;
        try {
            if ($entryPoint === 'constructor') {
                new Isikukood($input, $reference);
            } else {
                Isikukood::parse($input, $reference);
            }
        } catch (InvalidIsikukoodException $caught) {
            $exception = $caught;
        }

        expect($exception)->toBeInstanceOf(InvalidIsikukoodException::class)
            ->and($exception?->reason)->toBe(GenericInvalidReason::InvalidComponent)
            ->and($exception?->value)->toBe($input)
            ->and($exception?->getMessage())->toBe('Isikukood has an invalid leading digit: must be 1-6 (century + sex).');
    }

    expect(Isikukood::check($input, $reference))->toBe(GenericInvalidReason::InvalidComponent)
        ->and(Isikukood::tryParse($input, $reference))->toBeNull()
        ->and(Isikukood::isValid($input, $reference))->toBeFalse();
})->with(TestVectors::INVALID_COMPONENT);

it('parse throws the typed reason and tryParse returns null on invalid', function () use ($now): void {
    expect(fn () => Isikukood::parse('36805287359', $now))->toThrow(InvalidIsikukoodException::class);
    expect(Isikukood::tryParse('36805287359', $now))->toBeNull();

    $reason = null;
    try {
        Isikukood::parse('36805287359', $now);
    } catch (InvalidIsikukoodException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('is registered as a dual-facet Person + Tax number', function (): void {
    Registry::flush();

    $person = array_column(Registry::byKind(Kind::Person), 'class');
    $tax = array_column(Registry::byKind(Kind::Tax), 'class');

    expect($person)->toContain(Isikukood::class)
        ->and($tax)->toContain(Isikukood::class);
});

it('is distinct from the EE VAT number', function (): void {
    Registry::flush();

    $ee = array_column(Registry::byIso(Stdnum\Iso::EE), 'class');

    expect($ee)->toContain(Isikukood::class)
        ->and($ee)->toContain(Stdnum\EE\Vat::class);
});
