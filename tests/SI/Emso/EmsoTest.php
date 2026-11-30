<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Corroboration;
use Stdnum\Contract\Detectable;
use Stdnum\Contract\Formattable;
use Stdnum\Contract\Validator;
use Stdnum\GenericInvalidReason;
use Stdnum\Kind;
use Stdnum\Registry\Registry;
use Stdnum\SI\Emso;
use Stdnum\SI\EmsoFormat;
use Stdnum\SI\InvalidEmsoException;
use Stdnum\Tests\SI\Emso\TestVectors;

$now = new DateTimeImmutable('2026-06-15', new DateTimeZone('UTC'));

it('validates EMŠO synthetics across the century split', function (string $emso) use ($now): void {
    expect(Emso::isValid($emso, $now))->toBeTrue()
        ->and(Emso::check($emso, $now))->toBeNull();
})->with(TestVectors::VALID);

it('normalizes surrounding and internal whitespace', function (string $input, string $canonical): void {
    $emso = Emso::parse($input);

    expect($emso->value())->toBe($canonical)
        ->and($emso->compact())->toBe($canonical);
})->with(TestVectors::NORMALIZES);

it('rejects a wrong check digit as InvalidChecksum', function (string $emso) use ($now): void {
    expect(Emso::check($emso, $now))->toBe(GenericInvalidReason::InvalidChecksum);
})->with(TestVectors::INVALID_CHECKSUM);

it('rejects a wrong length as InvalidLength', function (string $emso): void {
    expect(Emso::check($emso))->toBe(GenericInvalidReason::InvalidLength);
})->with(TestVectors::INVALID_LENGTH);

it('rejects a non-digit value as InvalidFormat', function (string $emso): void {
    expect(Emso::check($emso))->toBe(GenericInvalidReason::InvalidFormat);
})->with(TestVectors::INVALID_FORMAT);

it('rejects a non-calendar date as InvalidDate', function (string $emso) use ($now): void {
    expect(Emso::check($emso, $now))->toBe(GenericInvalidReason::InvalidDate);
})->with(TestVectors::INVALID_DATE);

it('implements the core contracts and exposes value/compact', function () use ($now): void {
    $emso = new Emso('0101006500499', $now);

    expect($emso)->toBeInstanceOf(Validator::class)
        ->and($emso)->toBeInstanceOf(Formattable::class)
        ->and($emso)->toBeInstanceOf(Detectable::class)
        ->and($emso->value())->toBe('0101006500499')
        ->and($emso->compact())->toBe('0101006500499')
        ->and((string) $emso)->toBe('0101006500499')
        ->and($emso->jsonSerialize())->toBe('0101006500499');
});

it('corroborates the checksum and the embedded date', function (): void {
    expect(Emso::corroboration())->toBe([Corroboration::Checksum, Corroboration::EmbeddedDate]);
});

it('formats raw / masked', function () use ($now): void {
    $emso = new Emso('0101006500499', $now);

    expect($emso->format())->toBe('0101006500499')
        ->and($emso->format(EmsoFormat::Raw))->toBe('0101006500499')
        ->and($emso->format(EmsoFormat::Masked))->toBe('*******500499');
});

it('rejects a future birth date as InvalidDate (future-birth-date rule)', function () use ($now): void {
    expect(Emso::check('0101030500009', $now))->toBe(GenericInvalidReason::InvalidDate);  // 2030-01-01
});

it('parse throws the typed reason and tryParse returns null on invalid', function () use ($now): void {
    expect(fn () => Emso::parse('1506970501235', $now))->toThrow(InvalidEmsoException::class);
    expect(Emso::tryParse('1506970501235', $now))->toBeNull();

    $reason = null;
    try {
        Emso::parse('1506970501235', $now);
    } catch (InvalidEmsoException $e) {
        $reason = $e->reason;
    }
    expect($reason)->toBe(GenericInvalidReason::InvalidChecksum);
});

it('is registered as a Person-only number (the Slovenian tax number is separate)', function (): void {
    Registry::flush();

    $person = array_column(Registry::byKind(Kind::Person), 'class');
    $tax = array_column(Registry::byKind(Kind::Tax), 'class');

    expect($person)->toContain(Emso::class)
        ->and($tax)->not->toContain(Emso::class);
});

it('is distinct from the SI VAT number', function (): void {
    Registry::flush();

    $si = array_column(Registry::byIso(Stdnum\Iso::SI), 'class');

    expect($si)->toContain(Emso::class)
        ->and($si)->toContain(Stdnum\SI\Vat::class);
});

it('resolves both sides of the three-digit EMŠO birth-year boundary', function (string $value, string $date): void {
    $birthday = new DateTimeImmutable($date);
    expect(Emso::check($value, $birthday))->toBeNull()
        ->and(Emso::check($value, $birthday->modify('-1 day')))->toBe(GenericInvalidReason::InvalidDate);
})->with([
    ['0101799500001', '2799-01-01'],
    ['0101800500002', '1800-01-01'],
]);
